<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\PanelTestCase;

class ElfinderTest extends PanelTestCase
{
    const URL = '/admin/elfinder/connector';
    const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private $dir;
    private $server;

    protected function setUp(): void
    {
        parent::setUp();
        // elFinder reads the php globals directly
        $this->server = $_SERVER;
        $this->dir = 'test-uploads-'.bin2hex(random_bytes(4));
        mkdir(public_path($this->dir));
        config(['elfinder.dir' => [$this->dir]]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path($this->dir));
        $_SERVER = $this->server;
        $_GET = $_POST = $_FILES = [];
        parent::tearDown();
    }

    private function hash($name = '/')
    {
        return 'l1_'.rtrim(strtr(base64_encode($name), '+/=', '-_.'), '.');
    }

    private function connector($method, array $query, array $post = [], array $files = [])
    {
        $_GET = $query;
        $_POST = $post;
        $_FILES = $files;
        $_SERVER['REQUEST_METHOD'] = $method;
        \elFinder::$volumesCnt = 1; // part of the file ids, one per php process

        return $this->withSession(['_token' => 'good'])->call($method, self::URL.'?'.http_build_query($query), $post);
    }

    private function upload($name, $content, $mime = 'image/png')
    {
        $data = "data:$mime;base64,".base64_encode($content);

        return $this->connector('GET', ['cmd' => 'upload', 'target' => $this->hash(), 'upload' => [$data], 'name' => [$name], '_token' => 'good']);
    }

    private function files(): array
    {
        return array_map('basename', File::files(public_path($this->dir)));
    }

    public static function writingCommands(): array
    {
        return array_map(fn ($c) => [$c], [
            'archive', 'chmod', 'duplicate', 'editor', 'extract', 'mkdir', 'mkfile', 'netmount', 'paste', 'put',
            'rename', 'resize', 'rm', 'upload', 'zipdl', 'somethingnew', '',
        ]);
    }

    #[DataProvider('writingCommands')]
    public function testWritingCommandsNeedTheToken($cmd)
    {
        $this->loginWith('manage setup');
        foreach ([[], ['_token' => 'wrong'], ['_token' => ['good']]] as $token) {
            $this->connector('GET', ['cmd' => $cmd, 'target' => $this->hash(), 'name' => 'a.png'] + $token)->assertStatus(419);
        }
        $this->connector('GET', ['cmd' => [$cmd]])->assertStatus(419);
        $this->assertSame([], $this->files());
    }

    public function testNeedsTheSetupPermission()
    {
        $this->loginWith('start stop zones', 'manage users');
        $this->connector('GET', ['cmd' => 'open', 'init' => 1])->assertStatus(403);
        $this->get('/admin/elfinder')->assertStatus(403);
        $this->get('/admin/elfinder/popup/abc')->assertStatus(403);
    }

    public function testAnImageCanBeUploadedListedAndDeleted()
    {
        $this->loginWith('manage setup');

        $this->upload('icon.png', base64_decode(self::PNG))->assertOk()->assertJsonPath('added.0.name', 'icon.png');
        $this->assertSame(['icon.png'], $this->files());

        // reading needs no token
        $this->connector('GET', ['cmd' => 'open', 'init' => 1, 'target' => ''])->assertOk()->assertJsonFragment(['name' => 'icon.png']);

        $this->connector('GET', ['cmd' => 'rm', 'targets' => [$this->hash('icon.png')], '_token' => 'good'])->assertOk();
        $this->assertSame([], $this->files());
    }

    public static function refusedFiles(): array
    {
        return [
            'php' => ['a.php', '<?php echo 1;'],
            'php that looks like an image' => ['a.php', "GIF89a<?php echo 1;"],
            'html that looks like an image' => ['a.html', "GIF89a<script>alert(1)</script>"],
            'svg' => ['a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'php named as an image' => ['a.png', '<?php echo 1;'],
            'htaccess' => ['.htaccess', 'Options +Indexes'],
        ];
    }

    #[DataProvider('refusedFiles')]
    public function testOnlyRasterImagesAreAccepted($name, $content)
    {
        $this->loginWith('manage setup');
        foreach (['image/png', 'application/octet-stream', 'text/x-php', 'text/html', 'image/svg+xml'] as $declared) {
            $this->upload($name, $content, $declared);
        }
        foreach ($this->files() as $file) {
            // elFinder may change the extension to match the content: never to something else
            $this->assertMatchesRegularExpression('/\.(png|jpe?g|gif|webp)$/', $file);
            $this->assertStringStartsWith('image/', mime_content_type(public_path("$this->dir/$file")));
        }
        $this->assertNotContains($name, $this->files());
    }

    public function testAnImageCannotBeRenamedToPhp()
    {
        $this->loginWith('manage setup');
        $this->upload('icon.png', base64_decode(self::PNG));
        $this->connector('GET', ['cmd' => 'rename', 'target' => $this->hash('icon.png'), 'name' => 'icon.php', '_token' => 'good']);
        $this->assertSame(['icon.png'], $this->files());
    }

    public function testPopupsEscapeTheirParameters()
    {
        $this->loginWith('manage setup');
        $bad = "x'+alert(1)+'</script><script>alert(2)</script>";

        $html = $this->get('/admin/elfinder/filepicker/abc?type='.rawurlencode($bad))->assertOk()->getContent();
        $this->assertStringNotContainsString("'+alert(1)", $html);
        $this->assertStringNotContainsString('<script>alert(2)', $html);
        $html = $this->get('/admin/elfinder/filepicker/abc?type=image/png,image/gif')->getContent();
        $this->assertStringContainsString('onlyMimes: ["image\/png","image\/gif"],', $html);

        foreach (['popup', 'filepicker'] as $page) {
            $html = $this->get("/admin/elfinder/$page/".rawurlencode("x'+alert(1)+'"))->assertOk()->getContent();
            $this->assertStringNotContainsString("'+alert(1)", $html);
        }
        $this->assertStringContainsString('processSelectedFile(file.path, "browse_icon")', $this->get('/admin/elfinder/popup/browse_icon')->getContent());
    }
}

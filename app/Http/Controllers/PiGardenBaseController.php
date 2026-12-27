<?php
namespace App\Http\Controllers;

use App\CronHelper;
use App\Models\Icon;
use App\PiGardenSocketClient;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Redirect;

class PiGardenBaseController extends Controller
{
    /**
     * @var array data to pass view
     */
    protected $data = array();

    /**
     * Create a new controller instance.
     */
    public function __construct()
    {
        $this->data['status'] = null;
        $this->data['zones'] = null;
        $this->data['error'] = null;
        $this->data['weather'] = null;
        $this->data['last_rain_sensor'] = null;
        $this->data['last_rain_online'] = null;
        $this->data['date_time'] = null;
    }

    /**
     * Set data view from status retrived from socket server pigarden
     * @param $status status data retrived from socket server pigarden
     */
    protected  function setDataFromStatus($status)
    {
        $this->data['status'] = $status;
        $icons = $this->getIcons();

        $this->data['icons'] = $icons;

        $this->data['cron_open_in'] = [];
        if(property_exists($status, 'cron_open_in') && property_exists($status->cron_open_in, 'open_in') )
        {
            foreach($status->cron_open_in->open_in as $zone => $cron){
                $this->data['cron_open_in'][$zone] = $this->describeOpenIn(trans('pigarden.start'), $cron);
            }
        }
        if(property_exists($status, 'cron_open_in') && property_exists($status->cron_open_in, 'open_in_stop') )
        {
            foreach($status->cron_open_in->open_in_stop as $zone => $cron){
                $this->data['cron_open_in'][$zone] = empty($this->data['cron_open_in'][$zone]) ? '' : $this->data['cron_open_in'][$zone].'<br/>';
                $this->data['cron_open_in'][$zone] .= $this->describeOpenIn(trans('pigarden.end'), $cron);
            }
        }

        if(property_exists($status, 'zones'))
        {
            $this->data['zones'] = collect($status->zones);
            $this->data['zones']->each(function( &$zone, $id_zone) use ($icons) {
                $zone->name_stripped = str_replace('_', ' ', $zone->name);
                $zone->actionHref = route($zone->state == 0 ? 'zone.play' : 'zone.pause', ['zone' => $zone->name]);
                $zone->actionButtonClass = $zone->state == 0 ? 'fa-play' : 'fa-pause';
                $zone->actionButtonText = trans($zone->state == 0 ? 'pigarden.start' : 'pigarden.pause');

                if(isset($icons[$zone->name]) && $zone->state == 0 && $icons[$zone->name]->icon_close)
                    $zone->imageSrc = asset($icons[$zone->name]->icon_close);
                elseif(isset($icons[$zone->name]) && $zone->state != 0 && $icons[$zone->name]->icon_open)
                    $zone->imageSrc = asset($icons[$zone->name]->icon_open);
                else
                    $zone->imageSrc = asset('images/sprinkler-'.($zone->state == 0 ? 'pause' : 'play').'.gif');

                $zone->cronOpenInText = isset($this->data['cron_open_in'][$zone->name]) ? $this->data['cron_open_in'][$zone->name] : null;
            });
        }
        if(property_exists($status, 'error'))
        {
            $this->data['error'] = $status->error;
        }
        if(property_exists($status, 'last_weather_online'))
        {
            //$this->data['weather'] = $status->last_weather_online;
            try{
                $weather = new \stdClass();
                $weather->observation_time = Carbon::createFromTimestamp($status->last_weather_online->observation_epoch, $status->last_weather_online->local_tz_long)->format('d/m/Y H:i');
                if(property_exists($status->last_weather_online, 'display_location') && property_exists($status->last_weather_online->display_location, 'city') ){
                    $weather->observation_time = $status->last_weather_online->display_location->city.', '.$weather->observation_time;
                }
                $weather->weather = $this->transPiGarden($status->last_weather_online->weather);
                // Le icone meteo arrivano dal driver con URL in http:// e in due
                // forme storiche (icons.wxug.com e www.wunderground.com/static).
                //
                // Servite in http:// dentro una pagina https:// verrebbero
                // bloccate dal browser come mixed content e sparirebbero senza
                // errori visibili, quindi vanno normalizzate.
                //
                // Si normalizza su www.wunderground.com in https, VERIFICATO
                // funzionante (200, image/gif). NON su icons.wxug.com: quel
                // nome risolve ancora ma non risponde piu' in TLS, quindi
                // l'endpoint SVG a cui puntava il codice precedente e' morto.
                $iconUrl = $status->last_weather_online->icon_url;
                $legacyIconPrefixes = [
                    'http://icons.wxug.com/i/c/k/',
                    'http://www.wunderground.com/static/i/c/k/',
                ];
                $weather->icon_url = $iconUrl;
                foreach ($legacyIconPrefixes as $prefix) {
                    if ($iconUrl && 0 === strpos($iconUrl, $prefix)) {
                        $i = pathinfo($iconUrl);
                        $weather->icon_url = 'https://www.wunderground.com/static/i/c/k/'.$i['filename'].'.gif';
                        break;
                    }
                }
                $weather->temp_c = $status->last_weather_online->temp_c;
                $weather->feelslike_c = $status->last_weather_online->feelslike_c;
                $weather->relative_humidity = $status->last_weather_online->relative_humidity;
                $weather->wind_degrees = $status->last_weather_online->wind_degrees; // Gradi direzione vento
                $weather->wind_degress_style = "transform:rotate({$weather->wind_degrees}deg);-ms-transform:rotate({$weather->wind_degrees}deg);-webkit-transform:rotate({$weather->wind_degrees}deg);";
                $weather->wind_dir = $this->transPiGarden($status->last_weather_online->wind_dir);
                $weather->wind_kph = $status->last_weather_online->wind_kph;
                $weather->wind_gust_kph = $status->last_weather_online->wind_gust_kph; // Raffiche
                $weather->pressure_mb = $status->last_weather_online->pressure_mb;
                $weather->dewpoint_c = $status->last_weather_online->dewpoint_c; // Punto di rugiada

                $this->data['weather'] = $weather;
            } catch (\Exception $e) {
                $this->data['weather'] = null;
            }
        }
        if(property_exists($status, 'last_rain_sensor'))
        {
            $this->data['last_rain_sensor'] = $status->last_rain_sensor ? Carbon::createFromTimestamp($status->last_rain_sensor, config('pigarden.tz'))->format('d/m/Y H:i') : trans('pigarden.unknown');
        }
        if(property_exists($status, 'last_rain_online'))
        {
            $this->data['last_rain_online'] = $status->last_rain_online ? Carbon::createFromTimestamp($status->last_rain_online, config('pigarden.tz'))->format('d/m/Y H:i') : trans('pigarden.unknown');
        }
        if(property_exists($status, 'timestamp'))
        {
            $this->data['date_time'] = $status->timestamp ? Carbon::createFromTimestamp($status->timestamp, config('pigarden.tz'))->format('d/m/Y H:i') : '';
        }

    }

    /**
     * Describe the crontab line of a delayed start or stop, e.g. "Start: 09:08 (Monday)".
     *
     * The weekday comes from the date when the line does not tell it: depending on
     * its version, piGarden writes it or leaves "*". The result is shown as HTML.
     *
     * @param string $label
     * @param string|null $cron
     * @return string
     */
    protected function describeOpenIn($label, $cron)
    {
        if (empty($cron)) {
            return '';
        }

        $cron = CronHelper::normalize($cron);
        if (!preg_match('/^(\d{1,2}) (\d{1,2}) (\d{1,2}) (\d{1,2}) (\S+)$/', $cron, $m)) {
            return $label.': '.e($cron);
        }
        list(, $minute, $hour, $dom, $month, $dow) = $m;

        $now = Carbon::now(config('pigarden.tz'));
        $date = Carbon::create($now->year, (int) $month, (int) $dom, (int) $hour, (int) $minute, 0, config('pigarden.tz'));
        // Set in December for January
        if ($date->lt($now->copy()->subMonths(6))) {
            $date->addYear();
        }
        if (!preg_match('/^[0-7]$/', $dow)) {
            $dow = $date->dayOfWeekIso;
        }

        return $label.': '.$date->format('H:i').' ('.trans('cron.dow.dow-'.$dow).')';
    }

    /**
     * Translate a value coming from piGarden, falling back to the value itself.
     *
     * These strings (weather description, wind direction, status messages) are
     * produced by piGarden and used as translation keys. When a key is missing,
     * Laravel returns the key itself, so the UI would show literal text like
     * "pigarden.Nubi sparse". Showing the raw value is always better.
     *
     * @param string|null $value
     * @return string
     */
    protected function transPiGarden($value)
    {
        if ($value === null || $value === '') {
            return '';
        }

        $key = 'pigarden.'.$value;

        return \Lang::has($key) ? trans($key) : $value;
    }

    protected function makeError($description, $code=0)
    {
        $error = new \stdClass();
        $error->description = $description;
        $error->code = $code;
        return $error;
    }

    /**
     * Build a user friendly error from an exception.
     *
     * description: short, translated sentence shown to the user
     * title:       heading of the alert
     * hints:       list of things the user can check
     * detail:      raw technical message (file/line), shown collapsed
     *
     * @param \Throwable $e
     * @return \stdClass
     */
    protected function makeErrorFromException(\Throwable $e)
    {
        $error = $this->makeError($e->getMessage(), $e->getCode());
        $error->detail = $e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')';
        $error->hints = [];

        if ($e instanceof \App\PiGardenConnectionException) {
            $error->type = 'connection';
            $error->title = trans('pigarden.error_connection_title');
            $error->description = trans('pigarden.error_connection_description', ['target' => $e->getTarget()]);
            $error->hints = trans('pigarden.error_connection_hints');
        } else {
            $error->type = 'generic';
            $error->title = trans('pigarden.error_generic_title');
            $error->description = $this->transPiGarden($e->getMessage());
        }

        return $error;
    }

    /**
     * Set alert messages from status.
     * The alerts are shown as HTML, so they are escaped; the messages in the data
     * array are plain text, escaped by pigardenNotify() in base.js.
     * @param $status
     * @param bool $setFlash set messages in flesh session
     *
     */
    protected function setMessagesFromStatus($status, $setFlash=false)
    {
        $a = null;
        if(property_exists($status, 'info') && !empty($status->info))
        {
            $a = \Alert::info(e($this->transPiGarden($status->info)));
        }
        if(property_exists($status, 'warning') && !empty($status->warning))
        {
            $a = \Alert::warning(e($this->transPiGarden($status->warning)));
        }
        if(property_exists($status, 'error') && !empty($status->error->description))
        {
            $a = \Alert::error(e($this->transPiGarden($status->error->description)));
        }
        if(property_exists($status, 'success') && !empty($status->success))
        {
            $a = \Alert::success(e($this->transPiGarden($status->success)));
        }

        if($setFlash && !is_null($a))
        {
            $a->flash();
        }

        // Set messages in data array
        $m = array();
        foreach(\Alert::getMessages() as $type => $messages){
            foreach ($messages as $message){

                if(!isset($m[$type]))
                {
                    $m[$type] = array();
                }
                $m[$type][] = htmlspecialchars_decode($message, ENT_QUOTES);
            }
        }
        $this->data['messages'] = $m;

    }

    /**
     * Get json dashboard status
     * @param Request $request
     * @param string $extra_parameter
     * @return string
     */
    public function getJsonDashboardStatus(Request $request, $extra_parameter="")
    {
        $client = new PiGardenSocketClient();
        $status = null;
        try {
            $arr_extra_parameter = [];
            if (!empty($extra_parameter)){
                $arr_extra_parameter[] = $extra_parameter;
            }
            $status = $client->getSharedStatus($arr_extra_parameter);
        } catch (\Exception $e) {
            $status = new \stdClass();
            $status->error = $this->makeErrorFromException($e);
        }
        $this->setDataFromStatus($status);

        if (!empty($this->data['error']->description)) {
            // The dashboard shows the error in its own box (re-rendered here so
            // it appears/disappears as piGarden goes down/comes back). Don't
            // also raise a toast: it would pop up again on every poll.
            $this->data['messages'] = [];
            $this->data['error_html'] = view('_partials.pigarden_error', ['error' => $this->data['error']])->render();
        } else {
            $this->setMessagesFromStatus($status);
            $this->data['error_html'] = '';
        }

        return json_encode($this->data);
    }

    public function getIcons() {
        return Icon::where('enabled', 1)->get()->keyBy('zone');
    }

}

<?php
/**
 * Controller for pigarden admin pages
 */
namespace App\Http\Controllers\PiGardenBase;

use App\Http\Controllers\PiGardenBaseController;
use App\PiGardenScheduleException;
use App\PiGardenSocketClient;
use App\ScheduleHelper;
use App\CronHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Redirect;
use Validator;

class PiGardenAdminController extends PiGardenBaseController
{
    /**
     * Create a new controller instance.
     */
    public function __construct()
    {
        parent::__construct();
        $this->middleware('admin');
    }

    /**
     * Show the admin dashboard.
     *
     * @return \Illuminate\Http\Response
     */
    public function getDashboard()
    {
        $client = new PiGardenSocketClient();
        try {
            //$status = $client->getStatus(['get_cron_open_in']);
            $status = $client->getStatus();
            $this->setDataFromStatus($status);
            $this->setMessagesFromStatus($status);
        } catch (\Exception $e) {
            $this->data['error'] = $this->makeErrorFromException($e);
        }
        $this->data['title'] = trans('pigarden.dashboard'); // set the page title

        // App-owned dashboard view: Backpack 6 no longer resolves the old
        // backpack:: override namespace (see resources/views/dashboard.blade.php)
        return view('dashboard', $this->data);
    }

    /**
     * Open a solenoid
     * @param Request $request
     * @param $zone
     * @param $force
     * @return \Illuminate\Http\RedirectResponse|string
     */
    public function postZonePlay(Request $request, $zone, $force='')
    {
        $client = new PiGardenSocketClient();
        $status = null;
        try{
            if(!backpack_user()->hasPermissionTo('start stop zones', backpack_guard_name()))
                throw new \Exception("Permission denied");
            $status = $client->zoneOpen($zone, $force === 'force');
        } catch (\Exception $e) {
            $status = new \stdClass();
            $status->error = $this->makeErrorFromException($e);
        }
        $this->setDataFromStatus($status);
        $this->setMessagesFromStatus($status, !$request->ajax());

        return $request->ajax() ? json_encode($this->data) : Redirect::back();
    }

    /**
     * Open a solenoid in a delayed manner
     * @param Request $request
     * @param $zone
     * @param $start
     * @param $length
     * @param $force
     * @return \Illuminate\Http\RedirectResponse|string
     */
    public function postZonePlayIn(Request $request, $zone, $start, $length, $force='')
    {
        $client = new PiGardenSocketClient();
        $status = null;
        $start = (int)$start;
        $length = (int)$length;
        try{
            if(!backpack_user()->hasPermissionTo('start stop zones', backpack_guard_name()))
                throw new \Exception("Permission denied");

            if($start > 1440){
                throw new \Exception("Start time wrong: $start");
            }
            if($length > 600 || $length < 1){
                throw new \Exception("Length time is wrong: $length");
            }

            $status = $client->zoneOpenIn($zone, $start, $length, $force === 'force');
        } catch (\Exception $e) {
            $status = new \stdClass();
            $status->error = $this->makeErrorFromException($e);
        }
        $this->setDataFromStatus($status);
        $this->setMessagesFromStatus($status, !$request->ajax());

        return $request->ajax() ? json_encode($this->data) : Redirect::back();
    }

    /**
     * Cancell the programming for open a solenoid in daley manner
     * @param Request $request
     * @param $zone
     * @return \Illuminate\Http\RedirectResponse|string
     */
    public function postZonePlayInCancel(Request $request, $zone){
        $client = new PiGardenSocketClient();
        $status = null;
        try{
            if(!backpack_user()->hasPermissionTo('start stop zones', backpack_guard_name()))
                throw new \Exception("Permission denied");

            $status = $client->zoneOpenInCancel($zone);
        } catch (\Exception $e) {
            $status = new \stdClass();
            $status->error = $this->makeErrorFromException($e);
        }
        $this->setDataFromStatus($status);
        $this->setMessagesFromStatus($status, !$request->ajax());

        return $request->ajax() ? json_encode($this->data) : Redirect::back();
    }

    /**
     * Close a solenoid
     * @param Request $request
     * @param $zone
     * @return \Illuminate\Http\RedirectResponse|string
     */
    public function postZonePause(Request $request, $zone)
    {
        $client = new PiGardenSocketClient();
        $status = null;
        try{
            if(!backpack_user()->hasPermissionTo('start stop zones', backpack_guard_name()))
                throw new \Exception("Permission denied");

            $status = $client->zoneClose($zone);
        } catch (\Exception $e) {
            $status = new \stdClass();
            $status->error = $this->makeErrorFromException($e);
        }
        $this->setDataFromStatus($status);
        $this->setMessagesFromStatus($status, !$request->ajax());

        return $request->ajax() ? json_encode($this->data) : Redirect::back();
    }

    /**
     * Show edit zone page
     * @param Request $request
     * @param $zone
     * @return string
     */
    public function getZoneEdit(Request $request, $zone)
    {
        $zoneData = null;
        $zoneCron = ['open' => [], 'close' => [], 'strOpen' => [], 'strClose' => ''];
        $client = new PiGardenSocketClient();
        $status = null;
        try{
            $status = $client->getStatus(["get_cron:$zone", "get_cron_open_in:$zone get_schedule"]);
            $this->setDataFromStatus($status);
            $this->setMessagesFromStatus($status);
            if(isset($this->data['zones']) && $this->data['zones']->count()>0){
                $z = $this->data['zones']->all();
                foreach($z as $item)
                {
                    if($item->name == $zone)
                    {
                        $zoneData = $item;
                        break;
                    }
                }
            }

            if(property_exists($this->data['status'], 'cron'))
            {
                if(property_exists($this->data['status']->cron, 'open'))
                {
                    foreach($this->data['status']->cron->open as $i => $cron)
                    {
                        if($i == $zone)
                        {
                            $zoneCron['open'] = [];
                            $arrTmp = explode('%%', $cron);
                            if(count($arrTmp)>0)
                            {
                                foreach($arrTmp as $item)
                                {
                                    if(!empty($item)){
                                        $zoneCron['open'][] = CronHelper::explode($item) + ['string' => CronHelper::normalize($item)] ;
                                    }
                                }
                            }
                        }
                    }
                }
                if(property_exists($this->data['status']->cron, 'close'))
                {
                    foreach($this->data['status']->cron->close as $i => $cron)
                    {
                        if($i == $zone)
                        {
                            $zoneCron['close'] = [];
                            $arrTmp = explode('%%', $cron);
                            if(count($arrTmp)>0)
                            {
                                foreach($arrTmp as $item)
                                {
                                    if(!empty($item)) {
                                        $zoneCron['close'][] = CronHelper::explode($item) + ['string' => CronHelper::normalize($item)];
                                    }
                                }
                            }
                        }
                    }
                }

                $this->data['manageSchedule'] = false;
                if(property_exists($this->data['status'], 'schedule')) {
                    $this->data['manageSchedule'] = true;
                    $this->data['schedule'] = ScheduleHelper::getScheduleFromStatus($this->data['status']);
                    $this->data['sequenceSchedule'] = ScheduleHelper::getSequence($this->data['schedule']);
                    $this->data['scheduleZone'] = [];
                    if(isset($this->data['schedule']['alias'][$zone])) {
                        $this->data['scheduleZone'] = $this->data['schedule']['alias'][$zone];
                    }
                    $this->data['sequenceZone'] = [];
                    if(isset($this->data['sequenceSchedule'][$zone])){
                        $this->data['sequenceZone'] = $this->data['sequenceSchedule'][$zone];
                    }
                }

            }

        } catch (\Exception $e) {
            $zoneData = null;
            $this->data['error'] = $this->makeErrorFromException($e);
        }

        $this->data['zone'] = $zoneData;
        $this->data['cron'] = $zoneCron;
        $this->data['title'] = trans('pigarden.zone').' '.(!is_null($zoneData) && property_exists($zoneData, 'name_stripped') ? $zoneData->name_stripped : ''); // set the page title

        return view('zone.edit', $this->data);

    }

    /**
     * Save the opening and the closing schedules of a zone, always together: they
     * are in the same form, and saving only one type silently lost the changes
     * made to the other.
     * @param Request $request
     * @param $zone
     * @return string
     */
    public function postCronPut(Request $request, $zone){

        $allowed = [
            'min' => array_keys(CronHelper::getMinSelectItemArray()),
            'hour' => array_keys(CronHelper::getHourSelectItemArray()),
            'dom' => array_keys(CronHelper::getDomSelectItemArray()),
            'month' => array_keys(CronHelper::getMonthSelectItemArray()),
            'dow' => array_keys(CronHelper::getDowSelectItemArray()),
        ];

        // "type" tells a form without schedules (delete them all) from an incomplete request
        $data = ['type' => $request->input('type')];
        $validateRules = ['type' => 'required|in:all'];
        $scheduling = ['open' => [], 'close' => []];

        foreach (['open', 'close'] as $type) {
            foreach ($allowed as $field => $values) {
                $validateRules["$type.*.$field.*"] = 'required|in:'.implode(',', $values);
            }
            foreach ((array) $request->input($type) as $k => $cron) {
                $item = ['enable' => !empty($cron['enable'])];
                foreach (array_keys($allowed) as $field) {
                    $value = isset($cron[$field]) && is_string($cron[$field]) ? $cron[$field] : '';
                    $data[$type][$k][$field] = explode(',', $value);
                    $item[$field] = str_replace("$field-", '', $value);
                }
                $scheduling[$type][] = $item;
            }
        }

        $validator = Validator::make($data, $validateRules);

        if ($validator->fails()) {
            return redirect()
                ->back()
                ->withErrors($validator)
                ->withInput();
        }

        // Saving takes several commands: two at the same time would mix up
        $lock = Cache::lock('pigarden.schedules.'.$zone, 300);

        try{
            if(!backpack_user()->hasPermissionTo('manage cron zones', backpack_guard_name()))
                throw new \Exception("Permission denied");

            if (!$lock->get())
                throw new \Exception(trans('pigarden.cron.busy'));

            try {
                (new PiGardenSocketClient())->setZoneSchedules($zone, $scheduling['open'], $scheduling['close']);
            } finally {
                $lock->release();
            }
        } catch (PiGardenScheduleException $e) {
            Log::error("Schedules of zone $zone not saved ({$e->getOutcome()}): ".$e->getMessage());
            // In the page and not as a toast, which disappears after a few seconds
            return redirect()->back()->withErrors(trans('pigarden.cron.failed_'.$e->getOutcome()))->withInput();
        } catch (\Exception $e) {
            return redirect()->back()->withErrors($this->transPiGarden($e->getMessage()))->withInput();
        }

        \Alert::success(trans('pigarden.cron.success'))->flash();

        return redirect()->back();

    }

    /**
     * @param Request $request
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function getInitialSetup(Request $request){
        if(!backpack_user()->hasPermissionTo('manage setup', backpack_guard_name()))
            abort(403, "permission denied");

        $client = new PiGardenSocketClient();
        $status = null;

        try{
            $status = $client->getStatus();
            $this->setDataFromStatus($status);
            $this->setMessagesFromStatus($status);
        } catch (\Exception $e) {
            $zoneData = null;
            $this->data['error'] = $this->makeErrorFromException($e);
        }
        $this->data['title'] = trans('pigarden.initial_setup.title'); // set the page title

        return view('initial_setup', $this->data);

    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function postInitialSetup(Request $request){

        $client = new PiGardenSocketClient();
        $status = null;
        try{
            if(!backpack_user()->hasPermissionTo('manage setup', backpack_guard_name()))
                throw new \Exception("Permission denied");

            $client->setGeneralCron();
            \Alert::success(trans('pigarden.initial_setup.success'))->flash();
        } catch (\Exception $e) {
            \Alert::error(e($e->getMessage()))->flash();
        }

        return redirect()->back();
    }

    /**
     * @param Request $request
     * @param string $disable_scheduling
     * @return \Illuminate\Http\RedirectResponse|string
     */
    public function postZoneAllStop(Request $request, $disable_scheduling=null) {

        $client = new PiGardenSocketClient();
        $status = null;
        try{
            if(!backpack_user()->hasPermissionTo('start stop zones', backpack_guard_name()))
                throw new \Exception("Permission denied");

            if($disable_scheduling && !backpack_user()->hasPermissionTo('manage cron zones', backpack_guard_name()))
                throw new \Exception("Permission denied");

            $status = $client->zoneCloseAll(!empty($disable_scheduling));
        } catch (\Exception $e) {
            $status = new \stdClass();
            $status->error = $this->makeErrorFromException($e);
        }
        $this->setDataFromStatus($status);
        $this->setMessagesFromStatus($status, !$request->ajax());

        return $request->ajax() ? json_encode($this->data) : Redirect::back();

    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse|string
     */
    public function postZoneAllCronEnable(Request $request) {

        $client = new PiGardenSocketClient();
        $status = null;
        try{
            if(!backpack_user()->hasPermissionTo('manage cron zones', backpack_guard_name()))
                throw new \Exception("Permission denied");

            $status = $client->zoneAllCronEnable();
        } catch (\Exception $e) {
            $status = new \stdClass();
            $status->error = $this->makeErrorFromException($e);
        }
        $this->setDataFromStatus($status);
        $this->setMessagesFromStatus($status, !$request->ajax());

        return $request->ajax() ? json_encode($this->data) : Redirect::back();

    }



    /**
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse|string
     */
    public function postReboot(Request $request) {

        $client = new PiGardenSocketClient();
        $status = null;
        try{
            if(!backpack_user()->hasPermissionTo('shutdown restart', backpack_guard_name()))
                throw new \Exception("Permission denied");
            $status = $client->reboot();
        } catch (\Exception $e) {
            $status = new \stdClass();
            $status->error = $this->makeErrorFromException($e);
        }
        $this->setDataFromStatus($status);
        $this->setMessagesFromStatus($status, !$request->ajax());

        return $request->ajax() ? json_encode($this->data) : Redirect::back();

    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse|string
     */
    public function postPoweroff(Request $request) {

        $client = new PiGardenSocketClient();
        $status = null;
        try{
            if(!backpack_user()->hasPermissionTo('shutdown restart', backpack_guard_name()))
                throw new \Exception("Permission denied");
            $status = $client->poweroff();
        } catch (\Exception $e) {
            $status = new \stdClass();
            $status->error = $this->makeErrorFromException($e);
        }
        $this->setDataFromStatus($status);
        $this->setMessagesFromStatus($status, !$request->ajax());

        return $request->ajax() ? json_encode($this->data) : Redirect::back();

    }

}

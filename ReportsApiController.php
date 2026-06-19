<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Common\CommonController;
use App\Http\Controllers\Api\GlobalSentMailController;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Session;
use App\Models\Alarm\P1P2_Alarm;
use Illuminate\Http\Request;
use App\Models\Masters\DomainMaster;
use App\Models\Masters\CircleMaster;
use App\Models\Masters\UserCircleMaster;
use App\Http\Helpers\CustomHelpers;
use App\Models\Alarm\P1P2ChildAlarms;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Masters\UserDomainMaster;
use App\Models\Alarm\TTAcknowledgement;
use App\Models\Esclation\EsclationMatrixTXN;


class ReportsApiController extends Controller
{

    protected $globallySentMailController;
    public function __construct(GlobalSentMailController $globallySentMailController)
    {
        $this->globallySentMailController = $globallySentMailController;

        ini_set("memory_limit", "-1");
        $this->commonController = new CommonController;
    }

    private function findAccessedDomainList($userId)
    {

        $assignedDomainId = UserDomainMaster::where('USER_ID', $userId)->pluck('domain_id')->toArray();

        $domainNames =  DomainMaster::where('status', 1)
            ->whereIn('domain_id', $assignedDomainId)
            ->pluck('name')->values();
        return $domainNames;
    }


    private function userCircleList($userId)
    {

        $assignedCircleId = UserCircleMaster::where('user_id', $userId)->pluck('circle_id')->toArray();
        $circleNames = CircleMaster::where('status', 1)->whereIn('id', $assignedCircleId)->pluck('name')->values();
        return $circleNames;
    }


    public function eventTimeline(Request $request)
    {
        //dd($request->method(), $request->all());

        $cat = $request->query('cat', 'p1');
        $page = max(1, (int)$request->query('page', 1));
        $limit = max(1, (int)$request->query('limit', 500));
        $userId = $request->query('user_id');


        $allowedDomainAccess = $this->findAccessedDomainList($userId);

        $alarmIds = P1P2ChildAlarms::pluck('ALARM_ID')->toArray();

        $priority = match ($cat) {
            'p1' => ['P1'],
            'p2' => ['P2'],
            'p1p2' => ['P1', 'P2'],
            'ent' => ['P1', 'P2'],
        };

        //  Add this below it
        // if ($request->filled('priority')) {
        //     $priority = is_array($request->priority)
        //         ? $request->priority
        //         : explode(',', $request->priority);
        // }

        if (!is_array($priority)) {
            $priority = [$priority];
        }

        $priority = array_map('strtoupper', $priority);
        if ($request->isMethod('post')) {

            return $this->handlePostRequest($request, $priority, $allowedDomainAccess, $alarmIds, $page, $limit, 'CLOSE');
        } else {
            return $this->handleGetRequest($request, $priority, $allowedDomainAccess, $alarmIds, $page, $limit, 'CLOSE');
        }
    }



    private function handlePostRequest($request, $priority, $accessedDomainList, $alarmIds, $page, $limit, $status)
    {

        $mtx_alarm = P1P2_Alarm::with('p1p2ChildAlarms')
            //->whereNotIn('id', $alarmIds)
            ->whereIn('priority_by_p', $priority)
            ->where('CURRENT_STATUS', $status);


        $filterDomainArr = [];

        if (!empty($request->domain)) {
            $filterDomainArr = $request->domain;
            $mtx_alarm->whereIn('Domain', $filterDomainArr);
        } else {

            $mtx_alarm->whereIn('Domain', $accessedDomainList);
        }


        if ($request->start_date && $request->end_date) {
            $mtx_alarm->whereRaw("date(p1p2_alarms_tbl.CREATED_AT) >= '" . $request->start_date . "' AND date(p1p2_alarms_tbl.CREATED_AT) <= '" . $request->end_date . "'");
        }

        if ($request->search) {

            $this->applySearchFilter($mtx_alarm, $request->search);
        }

        // if (!empty($request->priority)) {
        //     $mtx_alarm->whereIn('MTX_PRIORITY', $request->priority);
        // }

        if (!empty($request->priority)) {
            $mtx_alarm->whereIn('priority_by_p', $request->priority);
        }


        if (!empty($request->circle)) {
            $mtx_alarm->whereIn('MTX_SPAN_CIR_NAME', $request->circle);
        }



        if (!empty($request->service_impact)) {

            if (count($request->service_impact) == 1) {

                $SA_array = ['SA', '1 - Service Affecting'];
                $NSA_array = ['NSA', '2 - Non Service Affecting'];
                $service_impact_array = (count($request->service_impact) == 1 && $request->service_impact[0] == 'SA') ? $SA_array : $NSA_array;
                $mtx_alarm->WhereIn('MTX_SERVICE_IMPACT', $service_impact_array);
            }
        }

        $mtx_alarm = $mtx_alarm->orderByDesc('CREATED_TIME')->paginate($limit, ['*'], 'page', $page);

        $mttrReport = [];
        $mttrReport['mttr_report'] = $mtx_alarm;
        $mttrReport['domainList'] = DomainMaster::select('domain_id', 'name', 'slug')->where('status', 1)->get();
        $mttrReport['circle'] = CircleMaster::where('status', 1)->select('name')->get();
        $mttrReport['domainArr'] = CustomHelpers::filterWiseTTCount(
            $status,
            $accessedDomainList,
            $filterDomainArr,
            $alarmIds,
            $request->start_date,
            $request->end_date,
            $request->search,
            $priority,
            $request->circle,
            $request->service_impact,

        );

        return $this->commonController->response('success', 'All data fetched successfully!', $mttrReport, 200);
    }


    private function handleGetRequest($request, $priority, $assignedDomainArr, $alarmIds, $page, $limit, $status)
    {

        $mtx_alarm = P1P2_Alarm::with('p1p2childAlarms', 'callHistory')
            ->whereNotIn('id', $alarmIds)
            ->select('MTX_UT_ID', 'MTX_NODE_NAME', 'MTX_HPSM_TT', 'MTX_HPSM_TT_CREATION_DATE', 'MTX_HPSM_TT_CREATION_TIME', 'MTX_HPSM_TT_CREATION_DATE', 'MTX_HPSM_TT_CREATION_DATE', 'MTX_ALARM_START_DATE', 'MTX_ALARM_START_TIME', 'MTX_ALARM_END_DATE', 'MTX_ALARM_END_TIME', 'CATEGORY', 'Issue_Resolved_Date', 'Issue_Resolved_Time', 'CREATED_TIME', 'MTX_SPAN_CIR_NAME', 'rca_name', 'Sub_Category', 'degraded_priority', 'priority_by_p', 'MTX_VENDOR', 'Domain')
            ->whereIn('priority_by_p', $priority)
            ->whereIn('Domain', $assignedDomainArr)
            ->where('CURRENT_STATUS', $status)
            ->orderByDesc('CREATED_TIME')
            ->paginate($limit, ['*'], 'page', $page);
        $mttrReport = [];
        $mttrReport['mttr_report'] = $mtx_alarm;
        $mttrReport['domainList'] = DomainMaster::select('domain_id', 'name', 'slug')->where('status', 1)->get();
        $mttrReport['circle'] = CircleMaster::where('status', 1)->select('name')->get();
        $mttrReport['domainArr'] = CustomHelpers::domainWiseTTCounts($status, $assignedDomainArr, $alarmIds, $priority);

        return response()->json(['status' => 200, 'data' => $mttrReport, 'message' => "MTTR Event Timeline Data"], 200);
    }

    private function applySearchFilter($query, $search)
    {

        $query->where(function ($q) use ($search) {

            $q->orWhere('MTX_HPSM_TT', 'LIKE', '%' . $search . '%')
                ->orWhere('MTX_UT_ID', 'LIKE', '%' . $search . '%')
                ->orWhere('MTX_NSSID', 'LIKE', '%' . $search . '%')
                ->orWhere('MTX_NODE_NAME', 'LIKE', '%' . $search . '%')
                ->orWhere('Domain', 'LIKE', '%' . $search . '%')
                ->orWhere('CATEGORY', 'LIKE', '%' . $search . '%')
                ->orWhere('Sub_Category', 'LIKE', '%' . $search . '%')
                ->orWhere('MTX_VENDOR', 'LIKE', '%' . $search . '%')
                ->orWhere('SPAN_CIRCLE_OWNER', 'LIKE', '%' . $search . '%')
                ->orWhere('MTX_ZONE', 'LIKE', '%' . $search . '%')
                //->orWhere('MTX_NODE_NAME', 'LIKE', '%' . $search . '%')
                //->orWhere('RCA', 'LIKE', '%' . $search . '%')
                ->orWhere('rca_name', 'LIKE', '%' . $search . '%')
                //->orWhere('MTX_ALARM_ID', 'LIKE', '%' . $search . '%')
                ->orWhere('Impact_Sms', 'LIKE', '%' . $search . '%')
                //->orWhere('MTX_ALARM_ISSUES_DETAILS', 'LIKE', '%' . $search . '%')
                ->orWhere('Issue_Content', 'LIKE', '%' . $search . '%');
            //->orWhere('MTX_CITY', 'LIKE', '%' . $search . '%')
            //->orWhere('Sub_Category', 'LIKE', '%' . $search . '%');
        });
    }

    //      public function exportSlaReport(Request $request)
    // {
    //     $todayStart = Carbon::today()->startOfDay();
    //     $todayEnd = Carbon::today()->endOfDay();

    //     $start_date = $request->query('start_Date') 
    //         ? Carbon::parse($request->query('start_Date'))->startOfDay() 
    //         : $todayStart;

    //     $end_date = $request->query('end_Date') 
    //         ? Carbon::parse($request->query('end_Date'))->endOfDay() 
    //         : $todayEnd;

    //     $userId = max(1, (int)$request->query('user_id'));
    //     $desk = $request->query('desk', 'p1');

    //     $priority = match ($desk) {
    //         'p1' => ['P1'],
    //         'p2' => ['P2'],
    //         'p1p2', 'ent' => ['P1', 'P2'],
    //         default => ['P1']
    //     };

    //     try {

    //         $alarmIds = P1P2ChildAlarms::pluck('ALARM_ID')->toArray();

    //         // ✅ FIXED DATE FILTER (NO DATE())
    //         $data = P1P2_Alarm::whereNotIn('id', $alarmIds)
    //             ->whereIn('priority_by_p', $priority)
    //             ->whereBetween('CREATED_AT', [$start_date, $end_date])
    //             ->orderBy('id', 'desc')
    //             ->get();

    //         return response()->stream(function () use ($data) {

    //             $output = fopen('php://output', 'w');

    //             fputcsv($output, [
    //                 'Domain','HPSM_TT','Circle','Node Name','NSSID','RCA Name',
    //                 'SDTT Closure Time','Priority','Calling Level Wise',
    //                 'CC alarm received time','Start Date','End Date','RFO',
    //                 'Last Call Attempted','Login','Within SLA Meet',
    //                 'Total Call Count','Just Spoke Level','Just Spoke Reason'
    //             ]);

    //             foreach ($data as $row) {

    //                 // ✅ HPSM MATCH FIX
    //                 $callHistories = DB::table('p1p2_call_history')
    //                     ->whereRaw('TRIM(HPSM_TT) = ?', [trim($row->MTX_HPSM_TT)])
    //                     ->orderBy('created_at', 'asc')
    //                     ->get();

    //                 // ✅ LEVEL NORMALIZATION
    //                 $levelsHitRaw = $callHistories->pluck('just_spoke_level')->filter()->toArray();

    //                 $levelsHit = [];
    //                 foreach ($levelsHitRaw as $lvl) {

    //                     $lvl = trim($lvl);

    //                     if (is_numeric($lvl)) {
    //                         $levelsHit[] = 'Level' . $lvl;
    //                     } else {
    //                         $lvl = strtoupper($lvl);
    //                         $lvl = str_replace(' ', '', $lvl);
    //                         $lvl = str_replace('LEVEL', 'Level', $lvl);
    //                         $levelsHit[] = $lvl;
    //                     }
    //                 }

    //                 $levelsHit = array_unique($levelsHit);

    //                 // ✅ CALLING LEVEL LOGIC
    //                 $levelOutput = [];

    //                 if ($row->priority_by_p == 'P1') {
    //                     for ($i = 1; $i <= 14; $i++) {
    //                         $key = "Level$i";
    //                         $levelOutput[] = "$key:" . (in_array($key, $levelsHit) ? 'Yes' : 'No');
    //                     }
    //                 } elseif ($row->priority_by_p == 'P2') {
    //                     foreach (['Level1','Level2','Level3','Level5'] as $key) {
    //                         $levelOutput[] = "$key:" . (in_array($key, $levelsHit) ? 'Yes' : 'No');
    //                     }
    //                 }

    //                 $callingLevelWise = !empty($levelOutput) 
    //                     ? implode(', ', $levelOutput) 
    //                     : 'No Calls';

    //                 $totalCallCount = $callHistories->count();
    //                 $lastCall = $callHistories->last();

    //                 $lastCallTime = $lastCall->created_at ?? '-';

    //                 $userName = '-';
    //                 if ($callHistories->first()?->USER_ID) {
    //                     $user = DB::table('p1p2_user_master')
    //                         ->where('USER_ID', $callHistories->first()->USER_ID)
    //                         ->first();
    //                     $userName = $user->FULL_NAME ?? '-';
    //                 }

    //                 $isUnder20Min = '-';
    //                 if ($callHistories->first()) {
    //                     $diff = Carbon::parse($callHistories->first()->created_at)
    //                         ->diffInMinutes(Carbon::parse($row->CREATED_AT));
    //                     $isUnder20Min = $diff < 20 ? 'Yes' : 'No';
    //                 }

    //                 // ✅ CSV ROW
    //                 fputcsv($output, [
    //                     $row->Domain ?? '-',
    //                     $row->MTX_HPSM_TT ?? '-',
    //                     $row->MTX_SPAN_CIR_NAME ?? '-',
    //                     $row->MTX_NODE_NAME ?? '-',
    //                     $row->MTX_NSSID ?? '-',
    //                     $row->rca_name ?? '-',
    //                     $row->MTX_ALARM_END_DATE 
    //                         ? Carbon::parse($row->MTX_ALARM_END_DATE)->format('d-M H:i A') 
    //                         : '-',
    //                     $row->priority_by_p ?? '-', // ✅ PRIORITY
    //                     $callingLevelWise,          // ✅ LEVEL DATA
    //                     $row->CREATED_AT 
    //                         ? Carbon::parse($row->CREATED_AT)->format('d-M Y H:i A') 
    //                         : '-',
    //                     $row->MTX_ALARM_START_DATE 
    //                         ? Carbon::parse($row->MTX_ALARM_START_DATE)->format('d-M Y H:i A') 
    //                         : '-',
    //                     $row->MTX_ALARM_END_DATE 
    //                         ? Carbon::parse($row->MTX_ALARM_END_DATE)->format('d-M Y H:i A') 
    //                         : '-',
    //                     $row->MTX_RFO ?? '-',
    //                     $lastCallTime,
    //                     $userName,
    //                     $isUnder20Min,
    //                     $totalCallCount,
    //                     $callHistories->first()->just_spoke_level ?? '-',
    //                     $callHistories->first()->just_spoke_reason ?? '-'
    //                 ]);
    //             }

    //             fclose($output);

    //         }, 200, [
    //             "Content-type" => "text/csv",
    //             "Content-Disposition" => "attachment; filename=SLA-report.csv",
    //         ]);

    //     } catch (\Exception $e) {
    //         return response()->json([
    //             'status' => 'failed',
    //             'message' => $e->getMessage()
    //         ], 500);
    //     }
    // }



    public function exportSlaReport(Request $request)
    {
        $todayDate = Carbon::today()->toDateString();
        $startDateInput = $request->query('start_date') ?? $request->query('start_Date');
        $endDateInput = $request->query('end_date') ?? $request->query('end_Date');
        $startDate = $startDateInput ? Carbon::parse($startDateInput)->toDateString() : $todayDate;
        $endDate = $endDateInput ? Carbon::parse($endDateInput)->toDateString() : $todayDate;

        $userId = max(0, (int)$request->query('user_id'));
        $desk = $request->query('desk', 'p1');

        $priority = match ($desk) {
            'p1' => ['P1'],
            'p2' => ['P2'],
            'p1p2' => ['P1', 'P2'],
            'ent' => ['P1', 'P2'],
        };

        $assignedCircleList = $userId > 0 ? $this->userCircleList($userId) : [];
        $accessedDomainList = $userId > 0 ? $this->findAccessedDomainList($userId) : [];
        $userCircleList = $userId > 0 ? UserCircleMaster::where('user_id', $userId)->pluck('circle_id') : collect();
        $hasAssignedCircles = !empty($userCircleList) && count($userCircleList) > 0;

        try {

            $alarmIds = P1P2ChildAlarms::pluck('ALARM_ID')->toArray();

            $P1P2Alarm = P1P2_Alarm::with(['callHistory.user', 'p1p2childAlarms'])
                ->whereNotIn('id', $alarmIds)
                ->whereIn('priority_by_p', $priority);

            $P1P2Alarm->whereRaw("date(CREATED_TIME) >= ? AND date(CREATED_TIME) <= ?", [$startDate, $endDate]);

            if ($request->domain) {
                $domainArray = $this->explodeStringfromURL($request->domain);
                $P1P2Alarm->whereIn('Domain', $domainArray);
            } elseif (!empty($accessedDomainList)) {
                $P1P2Alarm->whereIn('Domain', $accessedDomainList);
            }

            if ($request->circle) {
                $circleArr = $this->explodeStringfromURL($request->circle);
                $P1P2Alarm->whereIn('MTX_SPAN_CIR_NAME', $circleArr);
            } elseif ($hasAssignedCircles) {
                $P1P2Alarm->whereIn('MTX_SPAN_CIR_NAME', $assignedCircleList);
            }

            if (!empty($request->service_impact)) {
                $serviceImpactArr = is_array($request->service_impact) ? $request->service_impact : $this->explodeStringfromURL($request->service_impact);
                $P1P2Alarm->whereIn('MTX_IMPACT_DETAILS', $serviceImpactArr);
            }

            $search = trim((string)$request->search);
            if (!empty($search)) {
                $this->applySearchFilter($P1P2Alarm, $search);
            }


            $data = $P1P2Alarm->orderByDesc('id')->get();

            // ------------ START Export to CSV ----------------//
            $csvFileName = 'SLA-report-' . date('Y-m-d') . '.csv';

            $headers = [

                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            return response()->stream(function () use ($data) {

                $output = fopen('php://output', 'w');

                fputcsv($output, ['S/N', 'Priority', 'Domain', 'HPSM TT', 'Circle', 'Start Date', 'End Date', 'CC Alarm Received Time', 'RFO', 'Node Name', 'NSSID', 'RCA Name', 'Last Call Attempted', 'SDTT Closure Time', 'Login', 'Calling Level Wise', 'Within SLA Meet', 'Total Call Count', 'Just Spoke Level', 'Just Spoke Reason']);

                foreach ($data as $index => $row) {

                    $userName = '-';
                    $lastCallTime = '-';
                    $isUnder20Min = '-';
                    $totalCallCount = 0;
                    $justSpokeLevel = '-';
                    $justSpokeReason = '-';
                    $callingLevelWise = '-';

                    // Preload all call history records once per alarm
                    $normalizedHpsmTt = trim((string)$row->MTX_HPSM_TT);
                    $normalizedSdttId = trim((string)$row->MTX_UT_ID);

                    $callHistories = DB::table('p1p2_call_history')
                        ->where(function ($query) use ($normalizedHpsmTt, $normalizedSdttId) {
                            if (!empty($normalizedHpsmTt)) {
                                $query->whereRaw('TRIM(HPSM_TT) = ?', [$normalizedHpsmTt]);
                            }
                            if (!empty($normalizedSdttId)) {
                                $query->orWhereRaw('TRIM(SDTT_ID) = ?', [$normalizedSdttId]);
                            }
                        })
                        ->orderBy('created_at', 'asc')
                        ->get(['call_history_id', 'HPSM_TT', 'SDTT_ID', 'USER_ID', 'just_spoke_reason', 'just_spoke_level', 'person_level', 'event', 'created_at']);

                    $totalCallCount = $callHistories->count();

                    if ($totalCallCount > 0) {

                        $lastCall = $callHistories->last();
                        if (!empty($lastCall->created_at)) {
                            $lastCallTime = \Carbon\Carbon::parse($lastCall->created_at)->addMinutes(330)->format('d-M-Y h:i A');
                        }

                        $firstCall = $callHistories->first();
                        if (!empty($lastCall->USER_ID)) {
                            $userData = DB::table('p1p2_user_master')->where('USER_ID', $lastCall->USER_ID)->first();
                            $userName = $userData->FULL_NAME ?? '-';
                        }

                        $requiredLevels = $row->priority_by_p === 'P1'
                            ? range(1, 14)
                            : ($row->priority_by_p === 'P2' ? [1, 2, 3, 5] : []);

                        $normalizedHitLevels = [];
                        $hasConnectedCallWithin20Min = false;
                        $hasAnyRequiredLevelWithin20Min = false;
                        $hasAnyRequiredLevel = false;
                        foreach ($callHistories as $historyRow) {
                            $rawLevel = trim((string)($historyRow->just_spoke_level ?? ''));
                            if ($rawLevel === '') {
                                $rawLevel = trim((string)($historyRow->person_level ?? ''));
                            }
                            $rawLevel = strtoupper($rawLevel);
                            if ($rawLevel === '') {
                                continue;
                            }
                            preg_match('/\d+/', $rawLevel, $levelMatch);
                            if (!empty($levelMatch[0])) {
                                $levelNo = (int)$levelMatch[0];
                                $normalizedHitLevels[$levelNo] = true;

                                if (in_array($levelNo, $requiredLevels, true)) {
                                    $hasAnyRequiredLevel = true;
                                    if (!empty($historyRow->created_at)) {
                                        $alarmCreatedAt = \Carbon\Carbon::parse($row->CREATED_AT);
                                        $historyCreatedAt = \Carbon\Carbon::parse($historyRow->created_at);
                                        $diffForLevel = $historyCreatedAt->diffInMinutes($alarmCreatedAt);
                                        if ($diffForLevel < 20) {
                                            $hasAnyRequiredLevelWithin20Min = true;
                                            $eventText = strtolower(trim((string)($historyRow->event ?? '')));
                                            if (str_contains($eventText, 'connect')) {
                                                $hasConnectedCallWithin20Min = true;
                                            }
                                        }
                                    }
                                }
                            }
                        }

                        if (!empty($requiredLevels)) {
                            $levelSummary = [];
                            foreach ($requiredLevels as $requiredLevel) {
                                $isLevelHit = !empty($normalizedHitLevels[$requiredLevel]);
                                $levelSummary[] = 'Level ' . $requiredLevel . ':' . ($isLevelHit ? 'Yes' : 'No');
                            }
                            $callingLevelWise = implode(', ', $levelSummary);
                        } else {
                            $callingLevelWise = 'No Rule';
                        }

                        // Calculate time difference and required level match for SLA condition
                        $createdAt = \Carbon\Carbon::parse($row->CREATED_AT);
                        $callCreatedAt = \Carbon\Carbon::parse($firstCall->created_at);
                        $diffInMinutes = $callCreatedAt->diffInMinutes($createdAt);
                        $isWithin20Min = $diffInMinutes < 20;

                        $hasAllRequiredLevels = true;
                        foreach ($requiredLevels as $requiredLevel) {
                            if (empty($normalizedHitLevels[$requiredLevel])) {
                                $hasAllRequiredLevels = false;
                                break;
                            }
                        }

                        if ($row->priority_by_p === 'P1') {
                            $isUnder20Min = ($isWithin20Min && $hasAllRequiredLevels) ? 'Yes' : 'No';
                        } elseif ($row->priority_by_p === 'P2') {
                            $isUnder20Min = (($hasAnyRequiredLevel && $hasAnyRequiredLevelWithin20Min) || $hasConnectedCallWithin20Min) ? 'Yes' : 'No';
                        } else {
                            $isUnder20Min = $isWithin20Min ? 'Yes' : 'No';
                        }

                        $justSpokeLevel = $lastCall->just_spoke_level ?? '-';
                        $justSpokeReason = $lastCall->just_spoke_reason ?? '-';
                    }

                    $formattedUpdateTime = '-';
                    if (!empty($row->UPDATED_TIME)) {
                        $formattedUpdateTime = \Carbon\Carbon::parse($row->UPDATED_TIME)->format('d-M H:i A');
                    } elseif (!empty($row->MTX_ALARM_END_DATE)) {
                        $formattedUpdateTime = \Carbon\Carbon::parse($row->MTX_ALARM_END_DATE)->format('d-M H:i A');
                    }

                    $ccAlarmReceivedTime = '-';
                    if (!empty($row->CREATED_AT)) {
                        $ccAlarmReceivedTime = \Carbon\Carbon::parse($row->CREATED_AT)
                            ->format('d-M-Y h:i A');
                    }

                    fputcsv($output, [$index + 1, $row->priority_by_p, $row->Domain, $row->MTX_HPSM_TT, $row->MTX_SPAN_CIR_NAME, $row->MTX_ALARM_START_DATE, $row->MTX_ALARM_END_DATE, $ccAlarmReceivedTime, $row->MTX_RFO, $row->MTX_NODE_NAME, $row->MTX_NSSID, $row->rca_name, $lastCallTime, $formattedUpdateTime, $userName, $callingLevelWise, $isUnder20Min,  $totalCallCount,  $justSpokeLevel, $justSpokeReason]);
                }

                fclose($output);
            }, 200, $headers);
        } catch (\Exception $e) {

            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }

    public function slaReport(Request $request)
    {

        Log::debug('slaReport api');
        Log::debug($request->all());

        $page = max(1, (int)$request->query('page', 1));
        $limit = max(1, (int)$request->query('limit', 200));
        $userId = max(1, (int)$request->query('user_id'));
        $desk = $request->query('desk', 'p1');

        $priority = match ($desk) {
            'p1' => ['P1'],
            'p2' => ['P2'],
            'p1p2' => ['P1', 'P2'],
            'ent' => ['P1', 'P2'],
        };

        $allowedDomainAccess = $this->findAccessedDomainList($userId);
        $assignedCircleList = $this->userCircleList($userId);

        $alarmIds = P1P2ChildAlarms::pluck('ALARM_ID')->toArray();

        $userCircleList = UserCircleMaster::where('user_id', $userId)->pluck('circle_id');
        $userDomainList = UserDomainMaster::where('USER_ID', $userId)->pluck('domain_id');


        $domainList = DomainMaster::whereIn('domain_id', $userDomainList)->where('status', 1)->select('domain_id', 'name', 'slug')->get();

        if (!empty($userCircleList) && count($userCircleList) > 0) {

            $circleList = CircleMaster::whereIn('id', $userCircleList)->where('status', 1)->get();
        } else {

            $circleList = CircleMaster::where('status', 1)->get();
        }

        try {

            $query = P1P2_Alarm::with(['callHistory.user', 'p1p2childAlarms'])
                ->whereNotIn('id', $alarmIds)
                ->whereIn('priority_by_p', $priority);
            // ->whereIn('Domain',$allowedDomainAccess);


            if ($request->isMethod('post') && $request->start_date && $request->end_date) {

                $query->whereRaw("date(CREATED_TIME) >= '" . $request->start_date . "' AND date(CREATED_TIME) <= '" . $request->end_date . "'");
            } else {

                $query->whereDate('CREATED_TIME', Carbon::today());
            }

            // if($request->isMethod('post') && $request->Domain){
            //     Log::debug('dmain search here');
            //     Log::debug($request->Domain);
            //     $query->whereIn('Domain', $request->Domain);

            // }


            if ($request->isMethod('post') && $request->Domain) {

                $filterDomainArr = $request->Domain;

                $query->whereIn('Domain', $filterDomainArr);
            } else {

                $query->whereIn('Domain', $allowedDomainAccess);
            }

            $hasAssignedCircles = !empty($userCircleList) && count($userCircleList) > 0;

            if ($request->isMethod('post') && $request->MTX_SPAN_CIR_NAME) {

                $query->whereIn('MTX_SPAN_CIR_NAME', $request->MTX_SPAN_CIR_NAME);
            } else {

                if ($hasAssignedCircles) {

                    $query->whereIn('MTX_SPAN_CIR_NAME', $assignedCircleList);
                } else {

                    $allCircleNames = CircleMaster::pluck('name')->toArray();
                    $query->whereIn('MTX_SPAN_CIR_NAME', $allCircleNames);
                }
            }

            if ($request->isMethod('post') && $request->MTX_IMPACT_DETAILS) {

                $query->whereIn('MTX_IMPACT_DETAILS', $request->MTX_IMPACT_DETAILS);
            }

            if ($request->isMethod('post') && $request->search) {
                $this->applySearchFilter($query, $request->search);
            }
            //Log::debug($query->toSql());
            // return $query->get();

            $data = $query->orderByDesc('id')->paginate($limit, ['*'], 'page', $page);

            $responseArr = [

                'data' => $data,
                'circle' => CircleMaster::where('status', 1)->select('name')->get(),
                'domainList' => $domainList,
                'circle' => $circleList,
            ];

            return response()->json([
                'status' => 200,
                'data' => $responseArr,
                'message' => "SLA Report Data"
            ], 200);
        } catch (\Throwable $th) {

            return response()->json([
                'status' => 500,
                'data' => [],
                'message' => $th->getMessage()
            ], 500);
        }
    }

    public function slaReportOld(Request $request)
    {
        Log::debug('slaReport api');
        Log::debug($request->all());
        $page = max(1, (int)$request->query('page', 1));
        $limit = max(1, (int)$request->query('limit', 200));
        $userId = max(1, (int)$request->query('user_id'));
        $desk = $request->query('desk', 'p1');

        $priority = match ($desk) {
            'p1' => ['P1'],
            'p2' => ['P2'],
            'p1p2' => ['P1', 'P2'],
            'ent' => ['P1', 'P2'],
        };


        $allowedDomainAccess = $this->findAccessedDomainList($userId);

        $alarmIds = P1P2ChildAlarms::pluck('ALARM_ID')->toArray();

        try {

            $query = P1P2_Alarm::with(['callHistory.user', 'p1p2childAlarms'])
                ->whereNotIn('id', $alarmIds)
                ->whereIn('priority_by_p', $priority)
                ->whereIn('Domain', $allowedDomainAccess);


            if ($request->isMethod('post') && $request->start_date && $request->end_date) {

                $query->whereRaw("date(CREATED_TIME) >= '" . $request->start_date . "' AND date(CREATED_TIME) <= '" . $request->end_date . "'");
            } else {

                $query->whereDate('CREATED_TIME', Carbon::today());
            }

            if ($request->isMethod('post') && $request->Domain) {
                Log::debug('dmain search here');
                Log::debug($request->Domain);
                $query->whereIn('Domain', $request->Domain);
            }

            if ($request->isMethod('post') && $request->MTX_SPAN_CIR_NAME) {

                $query->whereIn('MTX_SPAN_CIR_NAME', $request->MTX_SPAN_CIR_NAME);
            }

            if ($request->isMethod('post') && $request->MTX_IMPACT_DETAILS) {

                $query->whereIn('MTX_IMPACT_DETAILS', $request->MTX_IMPACT_DETAILS);
            }

            if ($request->isMethod('post') && $request->MTX_IMPACT_DETAILS) {

                $query->whereIn('MTX_IMPACT_DETAILS', $request->MTX_IMPACT_DETAILS);
            }

            if ($request->isMethod('post') && $request->search) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('MTX_SPAN_CIR_NAME', 'like', '%' . $search . '%')
                        ->orWhere('MTX_HPSM_TT', 'like', '%' . $search . '%')
                        ->orWhere('MTX_ALARM_START_DATE', 'like', '%' . $search . '%')
                        ->orWhere('MTX_ALARM_START_TIME', 'like', '%' . $search . '%')
                        ->orWhere('MTX_IMPACT_DETAILS', 'like', '%' . $search . '%')
                        ->orWhere('Domain', 'like', '%' . $search . '%');
                });
            }
            //Log::debug($query->toSql());

            // $responseArr = [
            //     'data' => $query->get(),
            //     'body'=> $request->all(),
            //     'page'=> $page,
            //     'limit'=> $limit,
            // ];

            // return response()->json([
            //     'status' => 200,
            //     'data' =>$responseArr,
            //     'message' => "SLA insidejjjjjjjjjjjjjjjjjjjj Data"
            // ], 200);
            $data = $query->orderByDesc('id')->paginate($limit, ['*'], 'page', $page);
            // $p1p2CallHistory = $p1p2CallHistoryQuery->paginate($limit, ['*'], 'page', $page);

            $responseArr = [
                'data' => $data,
                'body' => $request->all(),

            ];

            return response()->json([
                'status' => 200,
                'data' => $responseArr,
                'message' => "SLA inside Data"
            ], 200);

            $responseArr = [
                'data' => $data,
                'body' => $request->all(),
                'circle' => CircleMaster::where('status', 1)->select('name')->get(),
            ];

            return response()->json([
                'status' => 200,
                'data' => $responseArr,
                'message' => "SLA Report Data"
            ], 200);
        } catch (\Throwable $th) {

            return response()->json([
                'status' => 500,
                'data' => [],
                'message' => $th->getMessage()
            ], 500);
        }
    }



    private function handleslaGetRequest($priority, $assignedDomainArr, $alarmIds, $page, $limit)
    {
        if (empty($assignedDomainArr) || !in_array($priority, $assignedDomainArr)) {
            return $this->commonController->response('failed', 'Unauthorized access', [], 403);
        }

        DB::enableQueryLog();

        $mtx_alarm = P1P2_Alarm::with('callHistory', 'p1p2childAlarms')
            ->whereNotIn('id', $alarmIds)
            ->where('priority_by_p', $priority)
            ->whereIn('Domain', $assignedDomainArr)
            ->orderByDesc('CREATED_TIME')
            ->paginate($limit, ['*'], 'page', $page);

        $query = DB::getQueryLog();
        Log::debug($query);


        $responseArr = [
            'data' => $mtx_alarm,

        ];

        return response()->json([
            'status' => 200,
            'data' => $responseArr,
            'message' => "SLA Report Data"
        ], 200);
    }

    private function handleslaPostRequest($request, $priority, $assignedDomainArr, $alarmIds, $page, $limit)
    {

        if (!in_array($priority, $assignedDomainArr)) {
            return $this->commonController->response('failed', 'Unauthorized access', [], 403);
        }

        $mtx_alarm = P1P2_Alarm::with('callHistory', 'p1p2childAlarms')
            ->whereNotIn('id', $alarmIds)
            ->where('priority_by_p', $priority);

        $filterDomainArr = [];

        if (!empty($request->domain)) {

            $domainMapping = [
                'RAN' => ['BSS'],
                'Microwave' => ['ACCESSMICROWAVENETWORK'],
                'Tx' => ['AGGREGATIONNETWORK', 'ACCESSOPTICALNETWORK', 'BACKBONENETWORK'],
                'PKC' => ['PKC'],
                'CLOUD' => ['VOLTE'],
                'IP' => ['CEN', 'CORE'],
            ];

            foreach ($request->domain as $cDom) {
                if (isset($domainMapping[$cDom])) {
                    $filterDomainArr = array_merge($filterDomainArr, $domainMapping[$cDom]);
                }
            }

            $mtx_alarm->whereIn('CATEGORY', $filterDomainArr);
        } else {
            $mtx_alarm->whereIn('CATEGORY', $assignedDomainArr);
        }


        if ($request->start_date && $request->end_date) {
            $mtx_alarm->whereRaw("date(p1p2_alarms_tbl.CREATED_AT) >= '" . $request->start_date . "' AND date(p1p2_alarms_tbl.CREATED_AT) <= '" . $request->end_date . "'");
        }

        if ($request->search) {
            $this->applySearchFilter($mtx_alarm, $request->search);
        }

        if (!empty($request->priority)) {
            $mtx_alarm->whereIn('MTX_PRIORITY', $request->priority);
        }

        if (!empty($request->circle)) {
            $mtx_alarm->whereIn('MTX_SPAN_CIR_NAME', $request->circle);
        }

        $mtx_alarm = $mtx_alarm->orderByDesc('CREATED_TIME')->paginate($limit, ['*'], 'page', $page);


        $responseArr = [
            'data' => $mtx_alarm,

        ];

        return response()->json([
            'status' => 200,
            'data' => $responseArr,
            'message' => "SLA Report Data"
        ], 200);
    }



    public function acknowledgeHPSMTT(Request $request)
    {
        try {
            if ($request->isMethod('post')) {
                $hpsmTT = $request->hpsmTT;


                $existingRecord = TTAcknowledgement::where('HPSMTT', $hpsmTT)->first();
                if ($existingRecord) {
                    return $this->commonController->response(
                        'error',
                        ["$hpsmTT already acknowledged!"],
                        [],
                        200
                    );
                }


                $acknowledgement = new TTAcknowledgement();
                $acknowledgement->HPSMTT = $hpsmTT;
                $acknowledgement->Domain = $request->domain;
                $acknowledgement->circle = $request->circle;
                $acknowledgement->Priority = $request->priority;
                $acknowledgement->service_impact = $request->service_impact;
                $acknowledgement->username = $request->username;
                $acknowledgement->SDTT = $request->SDTT;
                $acknowledgement->SDTT_Time = $request->SDTT_Time;
                $acknowledgement->status = $request->status;
                $acknowledgement->Acknowledge_time = $request->Acknowledge_time;
                $acknowledgement->TTA = $request->TTA;

                $acknowledgement->save();

                return $this->commonController->response(
                    'success',
                    ["$hpsmTT acknowledged successfully!"],
                    [],
                    200
                );
            } else {
                // Fetch acknowledgment data
                $acknowledge = TTAcknowledgement::select(
                    'HPSMTT',
                    'Domain',
                    'username',
                    'SDTT_Time',
                    'Acknowledge_time',
                    'TTA',
                    'status',
                    'Priority'
                )->orderByDesc('created_at')->get();

                $data = [
                    'acknowledge' => $acknowledge,
                    'domainList' => DomainMaster::select('domain_id', 'name', 'slug')
                        ->where('status', 1)
                        ->get(),
                ];

                return $this->commonController->response(
                    'success',
                    'All data fetched successfully!',
                    $data,
                    200
                );
            }
        } catch (\Throwable $th) {
            return $this->commonController->response('failed', $th->getMessage(), [], 500);
        }
    }



    public function acknowledgedReports(Request $request)
    {


        try {

            $desk = $request->query('desk', 'p1');
            $page = max(1, (int) $request->query('page', 1));
            $limit = max(1, (int) $request->query('limit', 100));
            $userId = $request->query('user_id');

            $accessedDomainList = $this->findAccessedDomainList($userId);



            $priority = match ($desk) {
                'p1' => ['P1'],
                'p2' => ['P2'],
                'p1p2' => ['P1', 'P2'],
            };

            if ($request->isMethod('post')) {

                return $this->postRequestAcknowledgedReports($request, $priority, $accessedDomainList, $page, $limit);
            } else {

                return $this->getRequestAcknowledgedReports($page, $limit, $priority);
            }
        } catch (\Throwable $th) {

            return  $this->commonController->response('failed', $th->getMessage(), [], 500);
        }
    }

    private function postRequestAcknowledgedReports($request, $priority, $accessedDomainList, $page, $limit)
    {


        $acknowledge = TTAcknowledgement::select('HPSMTT', 'Domain', 'circle', 'service_impact', 'Priority', 'username', 'SDTT_Time', 'Acknowledge_time', 'TTA', 'status');


        $filterDomainArr = [];

        if (!empty($request->domain)) {

            $filterDomainArr = $request->domain;
            $acknowledge->whereIn('Domain', $filterDomainArr);
        } else {

            $acknowledge->whereIn('Domain', $accessedDomainList);
        }

        if ($request->start_date && $request->end_date) {

            $acknowledge->whereRaw("date(p1p2_hpsmtt_acknowledgement.CREATED_AT) >= '" . $request->start_date . "' AND date(p1p2_hpsmtt_acknowledgement.CREATED_AT) <= '" . $request->end_date . "'");
        }

        if ($request->search) {

            $this->AcknowledgedapplySearchFilter($acknowledge, $request->search);
        }

        if (!empty($request->priority)) {
            $acknowledge->whereIn('Priority', $request->priority);
        }

        if (!empty($request->circle)) {
            $acknowledge->whereIn('circle', $request->circle);
        }


        if (!empty($request->service_impact)) {

            if (count($request->service_impact) == 1) {

                $SA_array = ['SA', '1 - Service Affecting'];
                $NSA_array = ['NSA', '2 - Non Service Affecting'];
                $service_impact_array = (count($request->service_impact) == 1 && $request->service_impact[0] == 'SA') ? $SA_array : $NSA_array;
                $acknowledge->WhereIn('service_impact', $service_impact_array);
            }
        }

        $acknowledge = $acknowledge->orderByDesc('created_at')->paginate($limit, ['*'], 'page', $page);

        $data = [

            'acknowledge' => $acknowledge,
            'domainList' => DomainMaster::select('domain_id', 'name', 'slug')->where('status', 1)->get(),
            'circle' => CircleMaster::where('status', 1)->select('name')->get(),
        ];

        return $this->commonController->response('success', 'All data fetched successfully!', $data, 200);
    }



    private function getRequestAcknowledgedReports($page, $limit, $priority)
    {

        $todayStart = Carbon::today()->startOfDay();
        $todayEnd = Carbon::today()->endOfDay();

        $acknowledge = TTAcknowledgement::select(
            'HPSMTT',
            'Domain',
            'username',
            'SDTT_Time',
            'Acknowledge_time',
            'TTA',
            'circle',
            'service_impact',
            'status',
            'Priority'
        )
            ->whereBetween('created_at', [$todayStart, $todayEnd]) // Filter today's data
            ->orderByDesc('created_at')
            ->whereIn('Priority', $priority)
            ->paginate($limit, ['*'], 'page', $page);

        $data = [
            'acknowledge' => $acknowledge,
            'domainList'  => DomainMaster::select('domain_id', 'name', 'slug')->where('status', 1)->get(),
            'circle'      => CircleMaster::where('status', 1)->select('name')->get(),
        ];

        return $this->commonController->response('success', 'All data fetched successfully!', $data, 200);
    }

    private function AcknowledgedapplySearchFilter($query, $search)
    {

        $query->where(function ($q) use ($search) {

            $q->orWhere('HPSMTT', 'LIKE', '%' . $search . '%')
                ->orWhere('Domain', 'LIKE', '%' . $search . '%')
                ->orWhere('Priority', 'LIKE', '%' . $search . '%')
                ->orWhere('circle', 'LIKE', '%' . $search . '%')
                ->orWhere('username', 'LIKE', '%' . $search . '%')
                ->orWhere('SDTT', 'LIKE', '%' . $search . '%')
                ->orWhere('SDTT_Time', 'LIKE', '%' . $search . '%')
                ->orWhere('service_impact', 'LIKE', '%' . $search . '%');
        });
    }

    private function explodeStringfromURL($str)
    {

        // Split the string into an array using '|' delimiter
        $array = explode('|', $str);

        // Trim any whitespace from each element in the array
        $array = array_map('trim', $array);

        return $array;
    }


    public function acknowledgeExport(Request $request)
    {


        $todayStart = Carbon::today()->startOfDay();
        $todayEnd = Carbon::today()->endOfDay();

        $start_date = $request->query('startDate') ? Carbon::parse($request->query('startDate'))->startOfDay() : $todayStart;
        $end_date = $request->query('endDate') ? Carbon::parse($request->query('endDate'))->endOfDay() : $todayEnd;

        $search = $request->query('search');
        $circle = $request->query('circle');
        $service_impact = $request->query('service_impact');
        $comingDomain = $request->query('domain');
        $priority = $request->query('cat', 'p1');
        $userId = $request->query('userId');

        $assignedDomainArr = $this->findAccessedDomainList($userId);

        $priority = match ($priority) {
            'p1' => ['P1'],
            'p2' => ['P2'],
            'p1p2' => ['P1', 'P2'],
        };

        try {


            $acknowledge = TTAcknowledgement::select(
                'HPSMTT',
                'Domain',
                'username',
                'SDTT_Time',
                'Acknowledge_time',
                'TTA',
                'circle',
                'Priority',
                'service_impact'
            )
                ->whereBetween('created_at', [$start_date, $end_date])
                ->orderByDesc('created_at');


            if (!empty($comingDomain)) {

                $comingDomain = $this->explodeStringfromURL($comingDomain);

                $acknowledge->whereIn('Domain', $comingDomain);
            } else {

                $acknowledge->whereIn('Domain', $assignedDomainArr);
            }



            if ($search) {
                $this->AcknowledgedapplySearchFilter($acknowledge, $request->search);
            }


            //CIRCLE FILTER
            if (!empty($circle)) {

                $circleArr = $this->explodeStringfromURL($circle);
                $acknowledge->whereIn('circle', $circleArr);
            }


            if (!empty($service_impact)) {

                $service_impact_Arr = $this->explodeStringfromURL($service_impact);

                $mappedServiceImpact = [];
                foreach ($service_impact_Arr as $impact) {
                    if ($impact === 'SA') {
                        $mappedServiceImpact = array_merge($mappedServiceImpact, ['SA', '1 - Service Affecting']);
                    } elseif ($impact === 'NSA') {
                        $mappedServiceImpact = array_merge($mappedServiceImpact, ['NSA', '2 - Non Service Affecting']);
                    }
                }

                // Apply the filter to the query
                $acknowledge->whereIn('service_impact', $mappedServiceImpact);
            }


            $mtx_alarm = $acknowledge->get();


            $csvFileName = 'acknowledge_report_' . date('Y-m-d') . '.csv';


            $headers = [

                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            // Return the response with appropriate headers and file content
            return response()->stream(function () use ($mtx_alarm) {

                $output = fopen('php://output', 'w');



                fputcsv($output, ['username', 'Domain', 'circle', 'Priority', 'Service_Impact', 'HPSMTT', 'SDTT_Time', 'Acknowledge_time', 'TTA']);

                foreach ($mtx_alarm as $row) {

                    fputcsv($output, [
                        $row->username,
                        $row->Domain,
                        $row->circle,
                        $row->Priority,
                        $row->service_impact,
                        $row->HPSMTT,
                        $row->SDTT_Time,
                        $row->Acknowledge_time,
                        $row->TTA,
                    ]);
                }

                fclose($output);
            }, 200, $headers);
        } catch (\Throwable $th) {

            return $th->getMessage();
        }
    }


    public function callFeedBack(Request $request)
    {


        try {


            $acknowledge = DB::table('test_call_history')->select(
                'created_at',
                'service_provider',
                'agent_number',
                'caller_number',
                'call_id',
                'call_duration',
                'descriptive_feedback',
                'rec_url',
                'descriptive_feedback',
                'SmartDesk',
                'ringing',
                'silence',
                'quality',
            )->orderByDesc('created_at');


            $mtx_alarm = $acknowledge->get();

            $csvFileName = 'C2C_Call_Qlt_Feed' . date('Y-m-d') . '.csv';

            $headers = [

                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            // Return the response with appropriate headers and file content
            return response()->stream(function () use ($mtx_alarm) {

                $output = fopen('php://output', 'w');



                fputcsv($output, [
                    'created_at',
                    'service_provider',
                    'agent_number',
                    'caller_number',
                    'call_id',
                    'call_duration',
                    'rec_url',
                    'SmartDesk',
                    'ringing',
                    'silence',
                    'quality',
                    'descriptive_feedback',

                ]);

                foreach ($mtx_alarm as $row) {

                    fputcsv($output, [
                        $row->created_at,
                        $row->service_provider,
                        $row->agent_number,
                        $row->caller_number,
                        $row->call_id,
                        $row->call_duration,
                        $row->rec_url,
                        $row->SmartDesk,
                        $row->ringing,
                        $row->silence,
                        $row->quality,
                        $row->descriptive_feedback,
                    ]);
                }

                fclose($output);
            }, 200, $headers);
        } catch (\Throwable $th) {

            return $th->getMessage();
        }
    }

    public function acknowledgeSentMail(Request $request)
    {

        $todayStart = Carbon::today()->startOfDay();
        $todayEnd = Carbon::today()->endOfDay();

        $start_date = $request->query('startDate') ? Carbon::parse($request->query('startDate'))->startOfDay() : $todayStart;
        $end_date = $request->query('endDate') ? Carbon::parse($request->query('endDate'))->endOfDay() : $todayEnd;
        $search = $request->query('search');
        $circle = $request->query('circle');
        $comingDomain = $request->query('domain');
        $priority = $request->query('cat', 'p1');
        $userId = $request->query('userId');

        $assignedDomainArr = $this->findAccessedDomainList($userId);

        $priority = match ($priority) {
            'p1' => ['P1'],
            'p2' => ['P2'],
            'p1p2' => ['P1', 'P2'],
        };

        try {

            $acknowledge = TTAcknowledgement::select(
                'HPSMTT',
                'Domain',
                'username',
                'SDTT_Time',
                'Acknowledge_time',
                'TTA',
                'circle',
                'service_impact'
            )
                ->whereBetween('created_at', [$start_date, $end_date])
                ->whereIn('Priority', $priority)
                ->orderByDesc('created_at');


            if (!empty($comingDomain)) {
                $comingDomain = $this->explodeStringfromURL($comingDomain);
                $acknowledge->whereIn('Domain', $comingDomain);
            } else {

                $acknowledge->whereIn('Domain', $assignedDomainArr);
            }

            if ($search) {
                $this->applySearchFilter($acknowledge, $request->search);
            }

            //CIRCLE FILTER
            if (!empty($circle)) {

                $circleArr = $this->explodeStringfromURL($circle);
                $acknowledge->whereIn('circle', $circleArr);
            }

            $acknowledge = $acknowledge->get();

            $mail_content = '
            <html>
                <head>
                    <style>
                             
                        body {
                            font-family: Arial, Helvetica, sans-serif;
                            background-color: #f0f0f0;
                        }
                        .container {
                            width: 75%;
                            margin: 0 auto;
                            padding: 20px;
                            background-color: #fff;
                            border-radius: 5px;
                            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
                        }
                        h1 {
                            color: #fff;
                            font-size: 25px;
                            font-weight: bold;
                            padding-top: 20px;
                            padding-bottom: 15px;
                            text-align: center;
                        }
                        p {
                            color: #444;
                            font-size: 12px;
                            line-height: 1.5;
                        }
                        table {
                            width: 100%;
                            border-collapse: collapse;
                            border: 1px solid #ccc;
                            margin-bottom: 10px;
                        }
                        th, td {
                            border: 1px solid #ccc;
                            padding: 8px;
                            text-align: center;
                        }
                        ul {
                            margin: 0;
                            padding-left: 20px;
                        }
                        .teambg {
                            background-color:#17A2B8;
                        }
                        .firstHeader{
                            background-color:#17A2B8;
                            color:#fff;
                        }
                        .tt-details{
                            background-color:#8080803d;
                        }

                        @keyframes blinker {
                            50% {
                                opacity: 0;
                            }
                            }

                        .nodeNotFound{
                            color:red;
                            animation: blinker 1s linear infinite;
                        
                            font-weight: bold;
                        }
                    </style>
                </head>
                    <body>
                        <div class="container">
                            <div class="teambg">
                                <h1>Hello Stakeholders, <br> Summary for Acknowledgement Report</h1>
                            </div>
                            <table>
                                <thead>
                                    <tr>
                                        <th colspan="8" class="firstHeader">Acknowledgement Report</th>
                                    </tr>
                                        <tr class="tt-details">
                                            <th>S.No</th>
                                            <th>Username</th>
                                            <th>Domain</th>
                                            <th>Circle</th>
                                            <th>HPSMTT</th>
                                            <th>SDTT_Time</th>
                                            <th>Acknow_time</th>
                                            <th>TTA</th>
                                        </tr>
                                    </thead>
                                    <tbody>';

            $serialNo = 1;
            foreach ($acknowledge as $row) {

                $mail_content .= '
                                            <tr>
                                                <td>' . $serialNo++ . '</td>
                                                <td>' . htmlspecialchars($row['username']) . '</td>
                                                <td>' . $row['Domain'] . '</td>
                                                <td>' . $row['circle'] . '</td>
                                                <td>' . $row['HPSMTT'] . '</td>
                                                <td>' . $row['SDTT_Time'] . '</td>
                                                <td>' . $row['Acknowledge_time'] . '</td>
                                                <td>' . $row['TTA'] . '</td>
                                            </tr>';
            }

            $mail_content .= '
                        </tbody>
                    </table>
                </div>
            </body>
        </html>';

            $subject = "CloudCatch - P1P2 SmartDesk - Acknowledgement Report";

            $to = $this->getmailIdforDifferentAction('Acknowledgement');

            $this->globallySentMailController->sendEmail($mail_content, $subject, $to);

            return redirect()->back();
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function userWiseSLAReportonMail(Request $request)
    {

        try {

            $userWiseSLAReport = $this->getUserSLAParams($request);


            $mail_content = '
            <html>
                <head>
                    <style>
                             
                        body {
                            font-family: Arial, Helvetica, sans-serif;
                            background-color: #f0f0f0;
                        }
                        .container {
                            width: 75%;
                            margin: 0 auto;
                            padding: 20px;
                            background-color: #fff;
                            border-radius: 5px;
                            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
                        }
                        h1 {
                            color: #fff;
                            font-size: 25px;
                            font-weight: bold;
                            padding-top: 20px;
                            padding-bottom: 15px;
                            text-align: center;
                        }
                        p {
                            color: #444;
                            font-size: 12px;
                            line-height: 1.5;
                        }
                        table {
                            width: 100%;
                            border-collapse: collapse;
                            border: 1px solid #ccc;
                            margin-bottom: 10px;
                        }
                        th, td {
                            border: 1px solid #ccc;
                            padding: 8px;
                            text-align: center;
                        }
                        ul {
                            margin: 0;
                            padding-left: 20px;
                        }
                        .teambg {
                            background-color:#17A2B8;
                        }
                        .firstHeader{
                            background-color:#17A2B8;
                            color:#fff;
                        }
                        .tt-details{
                            background-color:#8080803d;
                        }

                        @keyframes blinker {
                            50% {
                                opacity: 0;
                            }
                            }

                        .nodeNotFound{
                            color:red;
                            animation: blinker 1s linear infinite;
                        
                            font-weight: bold;
                        }
                    </style>
                </head>
                    <body>
                        <div class="container">
                            <div class="teambg">
                                <h1>Hello Stakeholders, <br> Summary for User wise SLA Report</h1>
                            </div>
                            <table>
                                <thead>
                                    <tr>
                                        <th colspan="8" class="firstHeader">User wise SLA Report</th>
                                    </tr>
                                        <tr class="tt-details">
                                            <th>S.No</th>
                                            <th>Username</th>
                                            <th>Domain</th>
                                            <th>Total Call Attempts</th>
                                            <th>In SLA</th>
                                            <th>Out of SLA</th>
                                           
                                        </tr>
                                    </thead>
                                    <tbody>';

            $serialNo = 1;
            foreach ($userWiseSLAReport as $row) {
                $mail_content .= '
                                            <tr>
                                                <td>' . $serialNo++ . '</td>
                                                <td>' . htmlspecialchars($row->desk_caller_name) . '</td>
                                                <td>' . $row->Domain . '</td>
                                                <td>' . $row->Total_Call_Attempts . '</td>
                                                <td>' . $row->With_In_SLA . '</td>
                                                <td>' . $row->Out_of_SLA . '</td>
                                            </tr>';
            }

            $mail_content .= '
                        </tbody>
                    </table>
                </div>
            </body>
        </html>';

            $subject = "CloudCatch - P1P2 SmartDesk - User wise SLA Report";


            $to = $this->getmailIdforDifferentAction('SLA Report');

            $this->globallySentMailController->sendMailSSH($mail_content, $subject, $to);

            return redirect()->back();
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }



    private function getmailIdforDifferentAction($action)
    {

        $to = '';
        if ($action == 'Zone') {

            $to = "sanjeev.bathre@vodafoneidea.com,prakash.kumar@cloudcatch.co";
            //$to ="ankkitsingh94840@gmail.com";
        } elseif ($action == 'Acknowledgement') {
            $to = "amishra@cloudcatch.co,prakash.kumar@cloudcatch.co";
            //$to ="ankkitsingh94840@gmail.com";
        } else {
            $to = "amishra@cloudcatch.co,prakash.kumar@cloudcatch.co";
            //$to ="ankkitsingh94840@gmail.com";
        }

        return $to;
    }

    // public function userWiseSLARepots(Request $request)
    // {
    //     try {
    //         $desk = $request->query('desk', 'p1p2');
    //         $page = max(1, (int) $request->query('page', 1));
    //         $limit = max(1, (int) $request->query('limit', 100));
    //         $userId = $request->query('user_id');

    //         // Fetch user-related domain and circle access
    //         $accessedDomainList = $this->findAccessedDomainList($userId);
    //         $assignedCircleList = $this->userCircleList($userId);

    //         $userCircleList = UserCircleMaster::where('user_id', $userId)->pluck('circle_id')->toArray();
    //         $userDomainList = UserDomainMaster::where('USER_ID', $userId)->pluck('domain_id')->toArray();

    //         $domainList = DomainMaster::whereIn('domain_id', $userDomainList)
    //             ->where('status', 1)
    //             ->select('domain_id', 'name', 'slug')
    //             ->get();

    //         $circleList = !empty($userCircleList)
    //             ? CircleMaster::whereIn('id', $userCircleList)->where('status', 1)->get()
    //             : CircleMaster::where('status', 1)->get();

    //         // Default filter values
    //         $startDate = Carbon::today()->toDateString();
    //         $endDate = Carbon::today()->toDateString();
    //         $search = null;
    //         $filterDomains = $accessedDomainList;
    //         $filterCircles = $assignedCircleList;

    //         if ($request->isMethod('post')) {
    //             if ($request->start_date && $request->end_date) {
    //                 $startDate = $request->start_date;
    //                 $endDate = $request->end_date;
    //             }

    //             if (!empty($request->domain)) {
    //                 $filterDomains = $request->domain;
    //             }

    //             if (!empty($request->circle)) {
    //                 $filterCircles = $request->circle;
    //             }

    //             if ($request->search) {
    //                 $search = '%' . $request->search . '%';
    //             }
    //         }

    //         // Safeguard against empty filters
    //         if (empty($filterDomains)) {
    //             $filterDomains = [0]; // ensures query doesn't break
    //         }

    //         $bindings = [$startDate, $endDate];

    //         $domainPlaceholders = implode(',', array_fill(0, count($filterDomains), '?'));
    //         $bindings = array_merge($bindings, $filterDomains);

    //         // Start SQL query
    //         $query = "
    //             SELECT 
    //                 ch.desk_caller_name, 
    //                 ch.Domain, 
    //                 COUNT(*) AS Total_Call_Attempts, 
    //                 SUM(CASE WHEN TIMESTAMPDIFF(MINUTE, a.created_at, ch.created_at) <= 20 THEN 1 ELSE 0 END) AS With_In_SLA, 
    //                 SUM(CASE WHEN TIMESTAMPDIFF(MINUTE, a.created_at, ch.created_at) > 20 THEN 1 ELSE 0 END) AS Out_of_SLA 
    //             FROM 
    //                 p1p2_call_history ch 
    //             INNER JOIN 
    //                 p1p2_alarms_tbl a 
    //             ON 
    //                 ch.HPSM_TT = a.MTX_HPSM_TT 
    //             WHERE 
    //                 DATE(ch.created_at) BETWEEN ? AND ?
    //                 AND ch.Domain IN ($domainPlaceholders)
    //         ";

    //         // Add circle filter if applicable
    //         if (!empty($filterCircles)) {
    //             $circlePlaceholders = implode(',', array_fill(0, count($filterCircles), '?'));
    //             $query .= " AND a.MTX_SPAN_CIR_NAME IN ($circlePlaceholders)";
    //             $bindings = array_merge($bindings, $filterCircles);
    //         }

    //         // Add search filter if provided
    //         if ($search) {
    //             $query .= " AND ch.desk_caller_name LIKE ?";
    //             $bindings[] = $search;
    //         }

    //         // Finalize query
    //         $query .= " GROUP BY ch.desk_caller_name, ch.Domain";

    //         // Execute and log query
    //         DB::enableQueryLog();
    //         $userWiseSLAReport = DB::select($query, $bindings);
    //         Log::debug(DB::getQueryLog());
    //         DB::disableQueryLog();

    //         return $this->commonController->response('success', 'All data fetched successfully!', [
    //             'userWiseSLAReport' => $userWiseSLAReport,
    //             'domainList' => $domainList,
    //             'circle' => $circleList,
    //         ], 200);
    //     } catch (\Throwable $th) {
    //         return $this->commonController->response('failed', $th->getMessage(), [], 500);
    //     }
    // }




    public function userWiseSLARepots(Request $request)
    {
        try {
            $desk = $request->query('desk', 'p1');
            $userId = $request->query('user_id');

            $accessedDomainList = $this->findAccessedDomainList($userId);
            $assignedCircleList = $this->userCircleList($userId);

            // Determine priority based on desk type
            $priority = match ($desk) {
                'p1' => ['P1'],
                'p2' => ['P2'],
                'p1p2' => ['P1', 'P2'],
            };

            $userCircleList = UserCircleMaster::where('user_id', $userId)->pluck('circle_id');
            $userDomainList = UserDomainMaster::where('USER_ID', $userId)->pluck('domain_id');

            $domainList = DomainMaster::whereIn('domain_id', $userDomainList)
                ->where('status', 1)
                ->select('domain_id', 'name', 'slug')
                ->get();

            $circleList = !empty($userCircleList) && count($userCircleList) > 0
                ? CircleMaster::whereIn('id', $userCircleList)->where('status', 1)->get()
                : CircleMaster::where('status', 1)->get();

            // Default date range = today
            $startDate = $request->start_date ?? Carbon::today()->startOfDay()->toDateString();
            $endDate   = $request->end_date ?? Carbon::today()->endOfDay()->toDateString();

            // Main query
            $query = DB::table('p1p2_call_history as ch')
                ->join('p1p2_alarms_tbl as a', 'ch.HPSM_TT', '=', 'a.MTX_HPSM_TT')
                ->select(
                    'ch.HPSM_TT',
                    'ch.desk_caller_name',
                    'ch.Domain',
                    DB::raw('COUNT(*) AS Total_Call_Attempts'),
                    DB::raw('SUM(CASE WHEN TIMESTAMPDIFF(MINUTE, a.created_at, ch.created_at) <= 20 THEN 1 ELSE 0 END) AS With_In_SLA'),
                    DB::raw('SUM(CASE WHEN TIMESTAMPDIFF(MINUTE, a.created_at, ch.created_at) > 20 THEN 1 ELSE 0 END) AS Out_of_SLA')
                )
                ->whereBetween(DB::raw('DATE(ch.created_at)'), [$startDate, $endDate]);

            // 🔹 Search filter
            if ($request->search) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('ch.Domain', 'LIKE', "%{$search}%")
                        ->orWhere('ch.desk_caller_name', 'LIKE', "%{$search}%")
                        ->orWhere('ch.HPSM_TT', 'LIKE', "%{$search}%");
                });
            }

            // 🔹 Domain filter
            if (!empty($request->domain)) {
                $query->whereIn('ch.Domain', (array) $request->domain);
            } else {
                $query->whereIn('ch.Domain', $accessedDomainList);
            }

            // 🔹 Circle filter
            if (!empty($request->circle)) {
                $query->whereIn('a.MTX_SPAN_CIR_NAME', (array) $request->circle);
            } else {
                if (!empty($userCircleList) && count($userCircleList) > 0) {
                    $query->whereIn('a.MTX_SPAN_CIR_NAME', $assignedCircleList);
                } else {
                    $allCircleNames = CircleMaster::pluck('name')->toArray();
                    $query->whereIn('a.MTX_SPAN_CIR_NAME', $allCircleNames);
                }
            }

            $userWiseSLAReport = $query->groupBy('ch.desk_caller_name', 'ch.Domain', 'ch.HPSM_TT')->get();

            $data = [
                'userWiseSLAReport' => $userWiseSLAReport,
                'domainList'        => $domainList,
                'circle'            => $circleList,
            ];

            return $this->commonController->response('success', 'All data fetched successfully!', $data, 200);
        } catch (\Throwable $th) {
            return $this->commonController->response('failed', $th->getMessage(), [], 500);
        }
    }




    public function userWiseSLAReportExport(Request $request)
    {
        try {

            /*$todayStart = Carbon::today()->startOfDay();
            $todayEnd = Carbon::today()->endOfDay();
            $start_date = $request->input('startDate') ? Carbon::parse($request->input('startDate'))->startOfDay() : $todayStart;
            $end_date = $request->input('endDate') ? Carbon::parse($request->input('endDate'))->endOfDay() : $todayEnd;

            $search = $request->input('search');
            $priority = $request->input('cat', 'p1');
           
            $priority = match ($priority) {
                'p1' => ['P1'],
                'p2' => ['P2'],
                'p1p2' => ['P1', 'P2'],
            };

            // Base query
            $query = "
                SELECT 
                    ch.desk_caller_name, 
                    ch.Domain, 
                    COUNT(*) AS Total_Call_Attempts, 
                    SUM(
                        CASE 
                            WHEN TIMESTAMPDIFF(MINUTE, a.created_at, ch.created_at) <= 20 THEN 1 
                            ELSE 0 
                        END
                    ) AS With_In_SLA, 
                    SUM(
                        CASE 
                            WHEN TIMESTAMPDIFF(MINUTE, a.created_at, ch.created_at) > 20 THEN 1 
                            ELSE 0 
                        END
                    ) AS Out_of_SLA 
                FROM 
                    p1p2_call_history ch 
                INNER JOIN 
                    p1p2_alarms_tbl a 
                ON 
                    ch.HPSM_TT = a.MTX_HPSM_TT 
                WHERE 
                    DATE(ch.created_at) BETWEEN :start_date AND :end_date
            ";

            $parameters = [
                'start_date' => $start_date->toDateString(),
                'end_date' => $end_date->toDateString(),
            ];

            // Add filters
            if ($search) {
                $query .= " AND ch.desk_caller_name LIKE :search";
                $parameters['search'] = '%' . $search . '%';
            }

            

            if (!empty($request->circle)) {
                $circles = is_array($request->circle) ? $request->circle : explode('|', $request->circle);
                $placeholders = implode(',', array_map(fn($circle) => "'" . addslashes($circle) . "'", $circles));
                $query .= " AND a.MTX_SPAN_CIR_NAME IN ($placeholders)";
            }
            
            if (!empty($request->domain)) {
                $domains = is_array($request->domain) ? $request->domain : explode('|', $request->domain);
                $placeholders = implode(',', array_map(fn($domain) => "'" . addslashes($domain) . "'", $domains));
                $query .= " AND a.Domain IN ($placeholders)";
            }
            
            $query .= " GROUP BY ch.desk_caller_name, ch.Domain";

           
            DB::enableQueryLog();
            $userWiseSLAReport = DB::select($query, $parameters);
            Log::debug(DB::getQueryLog());
            DB::disableQueryLog();*/

            $userWiseSLAReport = $this->getUserSLAParams($request);

            // CSV headers
            $csvFileName = 'user_wise_sla_report_' . date('Y-m-d') . '.csv';
            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0",
            ];

            // Stream CSV response
            return response()->stream(function () use ($userWiseSLAReport) {
                $output = fopen('php://output', 'w');
                fputcsv($output, ['User Name', 'Domain','HPSMTT','Total Calls Attempts', 'In SLA', 'Out SLA']);

                foreach ($userWiseSLAReport as $row) {
                    fputcsv($output, [
                        $row->desk_caller_name,
                        $row->Domain,
                        $row->HPSM_TT,
                        $row->Total_Call_Attempts,
                        $row->With_In_SLA,
                        $row->Out_of_SLA,
                    ]);
                }

                fclose($output);
            }, 200, $headers);
        } catch (\Throwable $th) {
            return $this->commonController->response('failed', $th->getMessage(), [], 500);
        }
    }

    private function getUserSLAParams($request)
    {

        try {

            $todayStart = Carbon::today()->startOfDay();
            $todayEnd = Carbon::today()->endOfDay();

            $start_date = $request->input('startDate') ? Carbon::parse($request->input('startDate'))->startOfDay() : $todayStart;
            $end_date = $request->input('endDate') ? Carbon::parse($request->input('endDate'))->endOfDay() : $todayEnd;

            $search = $request->input('search');
            $priority = $request->input('cat', 'p1');

            $priority = match ($priority) {
                'p1' => ['P1'],
                'p2' => ['P2'],
                'p1p2' => ['P1', 'P2'],
            };

            // Base query
            $query = "
                SELECT 
                    ch.HPSM_TT,
                    ch.desk_caller_name, 
                    ch.Domain, 
                    COUNT(*) AS Total_Call_Attempts, 
                    SUM(
                        CASE 
                            WHEN TIMESTAMPDIFF(MINUTE, a.created_at, ch.created_at) <= 20 THEN 1 
                            ELSE 0 
                        END
                    ) AS With_In_SLA, 
                    SUM(
                        CASE 
                            WHEN TIMESTAMPDIFF(MINUTE, a.created_at, ch.created_at) > 20 THEN 1 
                            ELSE 0 
                        END
                    ) AS Out_of_SLA 
                FROM 
                    p1p2_call_history ch 
                INNER JOIN 
                    p1p2_alarms_tbl a 
                ON 
                    ch.HPSM_TT = a.MTX_HPSM_TT 
                WHERE 
                    DATE(ch.created_at) BETWEEN :start_date AND :end_date
            ";

            $parameters = [
                'start_date' => $start_date->toDateString(),
                'end_date' => $end_date->toDateString(),
            ];

            // Add filters
            if ($search) {
                $query .= " AND ch.desk_caller_name LIKE :search";
                $parameters['search'] = '%' . $search . '%';
            }



            if (!empty($request->circle)) {
                $circles = is_array($request->circle) ? $request->circle : explode('|', $request->circle);
                $placeholders = implode(',', array_map(fn($circle) => "'" . addslashes($circle) . "'", $circles));
                $query .= " AND a.MTX_SPAN_CIR_NAME IN ($placeholders)";
            }

            if (!empty($request->domain)) {
                $domains = is_array($request->domain) ? $request->domain : explode('|', $request->domain);
                $placeholders = implode(',', array_map(fn($domain) => "'" . addslashes($domain) . "'", $domains));
                $query .= " AND a.Domain IN ($placeholders)";
            }

            $query .= " GROUP BY ch.desk_caller_name, ch.Domain,ch.HPSM_TT";


            DB::enableQueryLog();
            $userWiseSLAReport = DB::select($query, $parameters);


            Log::debug(DB::getQueryLog());
            DB::disableQueryLog();

            return $userWiseSLAReport;
        } catch (\Throwable $th) {
            return $this->commonController->response('failed', $th->getMessage(), [], 500);
        }
    }


    public function deskWiseSLARepots(Request $request)
    {

        try {

            $desk = $request->query('desk', 'p1');
            $page = max(1, (int) $request->query('page', 1));
            $limit = max(1, (int) $request->query('limit', 100));
            $userId = $request->query('user_id');
            $accessedDomainList = $this->findAccessedDomainList($userId);
            $yesterday = Carbon::yesterday();

            $priority = match ($desk) {
                'p1' => ['P1'],
                'p2' => ['P2'],
                'p1p2' => ['P1', 'P2'],
            };

            if ($request->isMethod('post')) {

                return $this->postRequestAcknowledgedReports($request, $priority, $accessedDomainList, $page, $limit);
            } else {

                $todayStart = Carbon::today()->startOfDay();
                $todayEnd = Carbon::today()->endOfDay();


                $query = DB::table('p1p2_alarms_tbl as alarms')
                    ->leftJoin('p1p2_call_history as calls', 'alarms.MTX_UT_ID', '=', 'calls.SDTT_ID')
                    ->select(
                        'alarms.priority_by_p',
                        'alarms.Domain',
                        DB::raw('COUNT(DISTINCT alarms.id) as domain_total_count'), // domainWiseSDTTS counts
                        DB::raw('COUNT(DISTINCT CASE WHEN calls.call_history_id IS NOT NULL THEN alarms.id END) as total_count'), // SLA counts
                        DB::raw('COUNT(DISTINCT CASE WHEN TIMESTAMPDIFF(MINUTE, alarms.created_time, calls.created_at) <= 20 THEN alarms.id END) as within_sla'),
                        DB::raw('COUNT(DISTINCT CASE WHEN TIMESTAMPDIFF(MINUTE, alarms.created_time, calls.created_at) > 20 THEN alarms.id END) as out_of_sla')
                    )
                    ->whereDate('alarms.created_at', $yesterday)
                    //->whereBetween('calls.created_at', [$todayStart, $todayEnd])
                    ->where('alarms.IS_BUNCH_TT', 'NO')
                    ->whereIn('alarms.priority_by_p', $priority)
                    ->groupBy('alarms.priority_by_p', 'alarms.Domain')
                    ->get();

                $formattedResults = [];

                foreach ($query as $row) {
                    $priority = $row->priority_by_p;
                    $domain = $row->Domain;

                    if (!isset($formattedResults[$priority])) {
                        $formattedResults[$priority] = [
                            'domainWiseSDTTS' => [],
                            'SDTTS_where_calls_were_attempts' => [],
                        ];
                    }

                    // Populate domainWiseSDTTS
                    $formattedResults[$priority]['domainWiseSDTTS'][$domain] = $row->domain_total_count;

                    // Populate domainWiseSLA
                    $formattedResults[$priority]['SDTTS_where_calls_were_attempts'][$domain] = [
                        'total_count' => $row->total_count,
                        'within_sla' => $row->within_sla,
                        'out_of_sla' => $row->out_of_sla,
                    ];
                }

                $data = [
                    'deskWiseSLAReport' => $formattedResults,
                    'domainList'  => DomainMaster::select('domain_id', 'name', 'slug')->where('status', 1)->get(),
                    'circle'      => CircleMaster::where('status', 1)->select('name')->get(),
                ];

                return $this->commonController->response('success', 'All data fetched successfully!', $data, 200);
            }
        } catch (\Throwable $th) {

            return  $this->commonController->response('failed', $th->getMessage(), [], 500);
        }
    }

    public function zoneNameNotDefinedInEscalation(Request $request)
    {

        try {

            $startDate = Carbon::now()->subDays(1)->toDateString();
            $endDate = Carbon::now()->toDateString();
            $sDate = Carbon::createFromFormat('Y-m-d', $startDate)->format('d-m-Y');


            $data = DB::table('p1p2_alarms_tbl')
                ->select('MTX_SUB_ZONE', DB::raw('COUNT(MTX_SUB_ZONE) as zone_count'), 'CATEGORY', 'MTX_SUB_ZONE', 'MTX_SPAN_CIR_NAME', 'MTX_NSSID', 'Domain')
                ->whereIn('Domain', ['TXN'])
                ->whereBetween('CREATED_AT', [$startDate, $endDate])
                ->groupBy('MTX_SUB_ZONE', 'CATEGORY', 'MTX_SPAN_CIR_NAME', 'MTX_NSSID', 'Domain')
                ->orderBy('zone_count', 'DESC')
                ->get();


            $result = [];

            $escalation_matrix_result = [];

            foreach ($data as $key => $row) {

                $subzone = trim($row->MTX_SUB_ZONE);
                $domain = trim($row->Domain);

                $circle = trim($row->MTX_SPAN_CIR_NAME);
                $new_escalation = EsclationMatrixTXN::where('Owner_Circle', $circle)
                    ->where('Domain', $domain)
                    ->where('Zone', $subzone)
                    ->first();


                if ($new_escalation) {

                    $personDetails = [
                        'Level1' => $new_escalation->PERSON1 ?? null,
                        'Level2' => $new_escalation->PERSON2 ?? null,
                        'Level3' => $new_escalation->PERSON3 ?? null,
                        'Level4' => $new_escalation->PERSON4 ?? null,
                        'Level5' => $new_escalation->PERSON5 ?? null,
                        'Level6' => $new_escalation->PERSON6 ?? null,
                        'Level7' => $new_escalation->PERSON7 ?? null,
                        'Level8' => $new_escalation->PERSON8 ?? null,
                        'Level9' => $new_escalation->PERSON9 ?? null,
                        'Level10' => $new_escalation->PERSON10 ?? null,
                        'Level11' => $new_escalation->PERSON11 ?? null,
                    ];

                    $remarks = '';
                    $missingPersons = [];
                    foreach ($personDetails as $personKey => $personValue) {
                        if (empty(trim($personValue))) {
                            $missingPersons[] = $personKey;
                        }
                    }

                    if (!empty($missingPersons)) {
                        $remarks = implode(', ', $missingPersons) . ' is not defined';
                    } else {
                        continue;
                    }


                    $escalation_matrix_result[] = [

                        'MTX_SUB_ZONE' => $row->MTX_SUB_ZONE,
                        'MTX_NSSID' => $row->MTX_NSSID,
                        'CATEGORY' => $row->CATEGORY,
                        'MTX_SPAN_CIR_NAME' => $row->MTX_SPAN_CIR_NAME,
                        'Zone_Count' => $row->zone_count,
                        //'Remarks' => $remarks,
                    ];
                } else {

                    $remarks = 'Node name is not defined';

                    $result[] = [

                        'MTX_SUB_ZONE' => $row->MTX_SUB_ZONE,
                        'MTX_NSSID' => $row->MTX_NSSID,
                        'CATEGORY' => $row->CATEGORY,
                        'MTX_SPAN_CIR_NAME' => $row->MTX_SPAN_CIR_NAME,
                        'Zone_Count' => $row->zone_count,
                        'Remarks' => $remarks,
                    ];
                }
            }


            $totalNodeNotFound = 0;
            $i = 1;

            foreach ($result as $row) {

                if ($row['Remarks'] == 'Node name is not defined') {
                    $totalNodeNotFound++;
                }
            }


            // dd($escalation_matrix_result);

            $subject = "CloudCatch - P1 & P2  SmartDesk - Zone Name Report for - $sDate";


            $mail_content = '
                       <html>
                        <head>
                            <style>
                                body {
                                    font-family: Arial, Helvetica, sans-serif;
                                    background-color: #f0f0f0;
                                }
                                .container {
                                    width: 75%;
                                    margin: 0 auto;
                                    padding: 20px;
                                    background-color: #fff;
                                    border-radius: 5px;
                                    box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
                                }
                                h1 {
                                    color: #fff;
                                    font-size: 25px;
                                    font-weight: bold;
                                    padding-top: 20px;
                                    padding-bottom: 15px;
                                    text-align: center;
                                }
                                p {
                                    color: #444;
                                    font-size: 12px;
                                    line-height: 1.5;
                                }
                                table {
                                    width: 100%;
                                    border-collapse: collapse;
                                    border: 1px solid #ccc;
                                    margin-bottom: 10px;
                                }
                                th, td {
                                    border: 1px solid #ccc;
                                    padding: 8px;
                                    text-align: center;
                                }
                                ul {
                                    margin: 0;
                                    padding-left: 20px;
                                }
                                .teambg {
                                    background-color:#17A2B8;
                                }
                                .firstHeader{
                                    background-color:#17A2B8;
                                    color:#fff;
                                }
                                .tt-details{
                                    background-color:#8080803d;
                                }

                                @keyframes blinker {
                                    50% {
                                        opacity: 0;
                                    }
                                }

                                .nodeNotFound{
                                    color:red;
                                    animation: blinker 1s linear infinite;
                                    font-weight: bold;
                                }
                            </style>
                        </head>
                        <body>
                            <div class="container">
                                <div class="teambg">
                                    <h1>Hello Stakeholders, <br>
                                    Summary - Yesterday - Zone/Subzone Not Found.
                                    </h1>
                                </div>

                                <table>
                                    <thead>
                                        <tr>
                                            <th colspan="7" class="firstHeader">Zone Name Not Found (' . $totalNodeNotFound . ') </th>
                                        </tr>

                                        <tr class="tt-details">
                                            <th>S/N</th>
                                            <th>Zone</th>
                                            <th>NSSID</th>
                                            <th>Category</th>
                                            <th>Circle</th>
                                            <th>Count</th>
                                            
                                        </tr>
                                    </thead>
                                    <tbody>';

            foreach ($result as $row) {
                $mail_content .= '
                                            <tr>
                                                <td>' . $i++ . '</td>
                                                <td>' . $row['MTX_SUB_ZONE'] . '</td>
                                                <td>' . $row['MTX_NSSID'] . '</td>
                                                <td>' . $row['CATEGORY'] . '</td>
                                                <td>' . $row['MTX_SPAN_CIR_NAME'] . '</td>
                                                <td>' . $row['Zone_Count'] . '</td>
                                            </tr>';
            }

            $mail_content .= '</tbody>
                                        
                                </table>

                                <p>
                                <br><br>Regards,<br>
                                CloudCatch P1&P2 SmartDesk SNOC Team
                                <br>Note – This is a system-generated mail. Do not reply.</p>
                            </div>
                        </body>
                        </html>';


            $to = $this->getmailIdforDifferentAction('Zone');

            $this->globallySentMailController->sendEmail($mail_content, $subject, $to);
        } catch (\Throwable $th) {
            Log::debug('ERROR IN E2E 24HOUR REPORT MAIL SENT: ' . $th->getMessage());
            //dd($th->getMessage());
        }
    }

    /**
     * KPI counts for compliance dashboard stat cards.
     * Uses P1P2DashboardComplianceController::complianceDashboard (batched SQL; avoid duplicating heavy logic in callsReport).
     */
    public function callsReportSummary(Request $request)
    {
        return app(P1P2DashboardComplianceController::class)->complianceDashboard($request);
    }

    /**
     * Paginated TT + call history (alarms ∪ orphan history). Heavy on large ranges — prefer callsReportNew for DB-level pagination.
     */
    public function callsReport(Request $request)
    {
        $page = max(1, (int)$request->query('page', 1));
        $limit = max(1, (int)$request->query('limit', 500));
        $userId = $request->query('user_id');
        $allowedDomainAccess = $this->findAccessedDomainList($userId);
        $desk = $request->query('desk') ?? 'p1p2';

        // ✅ Base query from alarm table with related call history
        $p1p2AlarmList = P1P2_Alarm::with('p1p2CallHistory')
            ->select(
                'id',
                'MTX_UT_ID',
                'MTX_HPSM_TT',
                'CREATED_AT',
                'Domain',
                'MTX_SERVICE_IMPACT',
                'SPAN_CIRCLE_OWNER',
                'MTX_ALARM_START_DATE',
                'MTX_ALARM_END_DATE',
                'priority_by_p'
            )
            ->orderBy('CREATED_AT', 'DESC');

        // ✅ Apply filters if POST method
        if ($request->isMethod('post')) {

            // Domain filter
            if (!empty($request->domain)) {
                $p1p2AlarmList->whereIn('Domain', $request->domain);
            } else {
                $p1p2AlarmList->whereIn('Domain', $allowedDomainAccess);
            }

            // Date range filter
            if ($request->start_date && $request->end_date) {
                $p1p2AlarmList->whereBetween(DB::raw('DATE(created_at)'), [$request->start_date, $request->end_date]);
            }

            // Service Impact filter
            if (!empty($request->input('service_impact'))) {
                $p1p2AlarmList->whereIn('MTX_SERVICE_IMPACT', (array) $request->input('service_impact'));
            }

            // Search filter
            if ($request->search) {
                $p1p2AlarmList->where(function ($query) use ($request) {
                    $query->orWhere('MTX_UT_ID', 'LIKE', '%' . $request->search . '%')
                        ->orWhere('MTX_HPSM_TT', 'LIKE', '%' . $request->search . '%');
                });
            }

            // Circle filter
            if (!empty($request->circle)) {
                $p1p2AlarmList->whereIn('SPAN_CIRCLE_OWNER', $request->circle);
            }
        } else {
            // Default: today's records
            $p1p2AlarmList->whereIn('Domain', $allowedDomainAccess)
                ->whereDate('created_at', '=', now()->toDateString());
        }

        // ✅ Fetch all filtered alarms
        $p1p2AlarmList = $p1p2AlarmList->get();

        // ✅ Grouping section for alarms (including their call history if any)
        $grouped = [];
        foreach ($p1p2AlarmList as $alarmList) {
            $tt = $alarmList['MTX_HPSM_TT'] ?? 'UNKNOWN_TT';

            if (!empty($alarmList['p1p2CallHistory']) && count($alarmList['p1p2CallHistory']) > 0) {
                foreach ($alarmList['p1p2CallHistory'] as $call) {
                    $personLevel = $call->person_level ?: 'Unknown';

                    $callDetails = [
                        'call_history_id' => $call->call_history_id,
                        'call_id' => $call->call_id,
                        'B_PARTY_NAME' => $call->B_PARTY_NAME,
                        'B_PARTY_NUMBER' => $call->B_PARTY_NUMBER,
                        'call_duration' => $call->call_duration,
                        'agent_number' => $call->agent_number,
                        'caller_number' => $call->caller_number,
                        'priority' => $call->Priority,
                        'desk_caller_name' => $call->created_at,
                        'event' => $call->event,
                        'created_at' => $call->created_at,
                        'person_level' => $personLevel,
                    ];

                    if (!isset($grouped[$tt])) {
                        $grouped[$tt] = [
                            'id' => $call->call_history_id,
                            'HPSM_TT' => $tt,
                            'domain' => $alarmList->Domain,
                            'circle' => $alarmList->SPAN_CIRCLE_OWNER,
                            'desk_caller_name' => $call->created_at,
                            'call_duration' => $call->call_duration,
                            'event' => $call->event,
                            'MTX_ALARM_START_DATE' => $alarmList->MTX_ALARM_START_DATE,
                            'MTX_ALARM_END_DATE' => $alarmList->MTX_ALARM_END_DATE,
                            'priority_by_p' => $alarmList->priority_by_p,
                            'impact' => $alarmList->MTX_SERVICE_IMPACT ?? 'NA',
                            'HPSM_TT_data' => [],
                        ];
                    }

                    if (!isset($grouped[$tt]['HPSM_TT_data'][$personLevel])) {
                        $grouped[$tt]['HPSM_TT_data'][$personLevel] = [];
                    }

                    $grouped[$tt]['HPSM_TT_data'][$personLevel][] = $callDetails;
                }
            } else {
                $grouped[$tt] = [
                    'id' => $alarmList->id,
                    'HPSM_TT' => $tt,
                    'domain' => $alarmList->Domain,
                    'circle' => $alarmList->SPAN_CIRCLE_OWNER,
                    'MTX_ALARM_START_DATE' => $alarmList->MTX_ALARM_START_DATE,
                    'MTX_ALARM_END_DATE' => $alarmList->MTX_ALARM_END_DATE,
                    'priority_by_p' => $alarmList->priority_by_p,
                    'impact' => $alarmList->MTX_SERVICE_IMPACT ?? 'NA',
                    'agent_pickup_time' => optional($alarmList->p1p2CallHistory->first())->agent_pickup_time ?? null,
                    'call_duration' => optional($alarmList->p1p2CallHistory->first())->call_duration ?? null,
                    // desk_caller_name accessed safely
                    'desk_caller_name' => optional($alarmList->p1p2CallHistory->first())->created_at ?? null,
                    'event' => optional($alarmList->p1p2CallHistory->first())->event ?? null,
                    'HPSM_TT_data' => [
                        'Unknown' => []
                    ]
                ];
            }
        }




        // Already covered TT from alarm + relation
        $existingTTs = array_keys($grouped);

        // Base query on call history
        $p1p2CallHistoryQuery = DB::table('p1p2_call_history')->orderBy('created_at', 'desc');

        // Exclude TTs that we already have from alarm side
        if (!empty($existingTTs)) {
            $p1p2CallHistoryQuery->where(function ($q) use ($existingTTs) {
                $q->whereNotIn('HPSM_TT', $existingTTs)
                    ->orWhereNull('HPSM_TT');
            });
        }

        // Apply same filters on call_history side
        if ($request->isMethod('post')) {
            // Domain filter
            if (!empty($request->domain)) {
                $filterDomainArr = $request->domain;
                $p1p2CallHistoryQuery->whereIn('Domain', $filterDomainArr);
            } else {
                $p1p2CallHistoryQuery->whereIn('Domain', $allowedDomainAccess);
            }

            // Date range filter
            if ($request->start_date && $request->end_date) {
                $p1p2CallHistoryQuery->whereBetween(DB::raw('DATE(created_at)'), [$request->start_date, $request->end_date]);
            }

            // Search filter – same helper as old implementation
            if ($request->search) {
                $this->applySearchFilterCallsReport($p1p2CallHistoryQuery, $request->search);
            }

            // Circle filter
            if (!empty($request->circle)) {
                $p1p2CallHistoryQuery->whereIn('circle', $request->circle);
            }

            // Service impact filter – if column exists on call history
            if (!empty($request->input('service_impact'))) {
                $p1p2CallHistoryQuery->whereIn('service_impact', (array) $request->input('service_impact'));
            }
        } else {
            // Default filter if GET
            $p1p2CallHistoryQuery
                ->whereIn('Domain', $allowedDomainAccess)
                ->whereDate('created_at', '=', now()->toDateString());
        }

        // Execute call history query for TTs not present in alarm list
        $rawHistoryData = $p1p2CallHistoryQuery->get();

        // Group direct call_history-only TTs into same structure as above
        foreach ($rawHistoryData as $call) {

            // 🔥 IMPORTANT FIX
            $tt = $call->HPSM_TT
                ? $call->HPSM_TT
                : 'NO_TT_' . $call->call_history_id;

            $personLevel = $call->person_level ?: 'Unknown';

            $callDetails = [
                'call_history_id' => $call->call_history_id,
                'call_id' => $call->call_id,
                'B_PARTY_NAME' => $call->B_PARTY_NAME,
                'B_PARTY_NUMBER' => $call->B_PARTY_NUMBER,
                'call_duration' => $call->call_duration,
                'agent_number' => $call->agent_number,
                'caller_number' => $call->caller_number,
                'priority' => $call->Priority,
                'desk_caller_name' => $call->created_at,
                'event' => $call->event ?? null,
                'created_at' => $call->created_at,
                'person_level' => $personLevel,
            ];

            if (!isset($grouped[$tt])) {
                $grouped[$tt] = [
                    'id' => $call->call_history_id,
                    'HPSM_TT' => $call->HPSM_TT ?? 'NA',
                    'domain' => $call->Domain,
                    'circle' => $call->circle,
                    'MTX_ALARM_START_DATE' => null,
                    'MTX_ALARM_END_DATE' => null,
                    'priority_by_p' => $call->Priority ?? null,
                    'impact' => $call->service_impact ?? 'NA',
                    'desk_caller_name' => $call->created_at,
                    'event' => $call->event ?? null,
                    'HPSM_TT_data' => [],
                ];
            }

            $grouped[$tt]['HPSM_TT_data'][$personLevel][] = $callDetails;
        }


        // ✅ Convert grouped array to paginated collection
        $collection = collect(array_values($grouped));

        $paginated = new LengthAwarePaginator(
            $collection->forPage($page, $limit),
            $collection->count(),
            $limit,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        // ✅ Prepare final response
        $data = [
            'p1p2CallHistory' => $paginated,
            'domainList' => DomainMaster::select('domain_id', 'name', 'slug')->where('status', 1)->get(),
            'circle' => CircleMaster::where('status', 1)->select('name')->get(),
        ];

        return $this->commonController->response('success', 'All data fetched successfully!', $data, 200);
    }


    // public function callsReport(Request $request)
    // {
    //     $page = max(1, (int)$requeste->query('page', 1));
    //     $limit = max(1, (int)$request->query('limit', 500));
    //     $userId = $request->query('user_id');
    //     $allowedDomainAccess = $this->findAccessedDomainList($userId);
    //     $desk = $request->query('desk') ?? 'p1p2';

    //     $p1p2CallHistoryQuery = DB::table('p1p2_call_history')->orderBy('created_at', 'desc');

    //     // Apply filters if POST method
    //     if ($request->isMethod('post')) {

    //         // Domain filter
    //         if (!empty($request->domain)) {
    //             $filterDomainArr = $request->domain;
    //             $p1p2CallHistoryQuery->whereIn('Domain', $filterDomainArr);
    //         } else {
    //             $p1p2CallHistoryQuery->whereIn('Domain', $allowedDomainAccess);
    //         }

    //         // Date range filter
    //         if ($request->start_date && $request->end_date) {
    //             $p1p2CallHistoryQuery->whereBetween(DB::raw('DATE(created_at)'), [$request->start_date, $request->end_date]);
    //         }

    //         // Search filter (uses external method)
    //         if ($request->search) {
    //             $this->applySearchFilterCallsReport($p1p2CallHistoryQuery, $request->search);
    //         }

    //         // Circle filter
    //         if (!empty($request->circle)) {
    //             $p1p2CallHistoryQuery->whereIn('circle', $request->circle);
    //         }

    //     } else {
    //         // Default filter if GET
    //         $p1p2CallHistoryQuery->whereIn('Domain', $allowedDomainAccess)->whereDate('created_at', '=', now()->toDateString());
    //     }

    //     // Execute query
    //     $rawData = $p1p2CallHistoryQuery->get();

    //     // Grouping
    //     $grouped = [];
    //     foreach ($rawData as $call) {
    //         $tt = $call->HPSM_TT;
    //         $personLevel = $call->person_level ?: 'Unknown';

    //         $callDetails = [
    //             'call_history_id' => $call->call_history_id,
    //             'call_id' => $call->call_id,
    //             'B_PARTY_NAME' => $call->B_PARTY_NAME,
    //             'B_PARTY_NUMBER' => $call->B_PARTY_NUMBER,
    //             'call_duration' => $call->call_duration,
    //             'agent_number' => $call->agent_number,
    //             'caller_number' => $call->caller_number,
    //             'priority' => $call->Priority,
    //             'created_at' => $call->created_at,
    //             'person_level' => $personLevel,
    //         ];

    //         if (!isset($grouped[$tt])) {
    //             $grouped[$tt] = [
    //                 'id' => $call->call_history_id,
    //                 'HPSM_TT' => $tt,
    //                 'domain' => $call->Domain,
    //                 'circle' => $call->circle,
    //                 'HPSM_TT_data' => [],
    //             ];
    //         }

    //         if (!isset($grouped[$tt]['HPSM_TT_data'][$personLevel])) {
    //             $grouped[$tt]['HPSM_TT_data'][$personLevel] = [];
    //         }

    //         $grouped[$tt]['HPSM_TT_data'][$personLevel][] = $callDetails;
    //     }

    //     // Convert grouped array to collection for pagination
    //     $collection = collect(array_values($grouped));

    //     $paginated = new LengthAwarePaginator(
    //         $collection->forPage($page, $limit),
    //         $collection->count(),
    //         $limit,
    //         $page,
    //         ['path' => request()->url(), 'query' => request()->query()]
    //     );

    //     $data = [
    //         'p1p2CallHistory' => $paginated,
    //         'domainList' => DomainMaster::select('domain_id', 'name', 'slug')->where('status', 1)->get(),
    //         'circle' => CircleMaster::where('status', 1)->select('name')->get(),
    //     ];

    //     return $this->commonController->response('success', 'All data fetched successfully!', $data, 200);
    // }





    public function callsReportNew(Request $request)
    {

        $page = max(1, (int)$request->query('page', 1));
        $limit = max(1, (int)$request->query('limit', 500));
        $userId = $request->query('user_id');
        $allowedDomainAccess = $this->findAccessedDomainList($userId);

        $desk = $request->query('desk') ?? 'p1p2';


        $filterDomainArr = [];

        $p1p2CallHistoryQuery = DB::table('p1p2_call_history')
            ->select(
                'HPSM_TT',
                'Domain',
                'Circle',
                'Priority',
                DB::raw('MAX(created_at) as created_at'),
                DB::raw('MAX(CASE WHEN person_level = "L1" THEN B_PARTY_NAME END) as L1_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L1" THEN call_duration END) as L1_call_duration'),
                DB::raw('MAX(CASE WHEN person_level = "L2" THEN B_PARTY_NAME END) as L2_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L2" THEN call_duration END) as L2_call_duration'),
                DB::raw('MAX(CASE WHEN person_level = "L3" THEN B_PARTY_NAME END) as L3_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L3" THEN call_duration END) as L3_call_duration'),
                DB::raw('MAX(CASE WHEN person_level = "L4" THEN B_PARTY_NAME END) as L4_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L4" THEN call_duration END) as L4_call_duration'),
                DB::raw('MAX(CASE WHEN person_level = "L5" THEN B_PARTY_NAME END) as L5_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L5" THEN call_duration END) as L5_call_duration'),
                DB::raw('MAX(CASE WHEN person_level = "L6" THEN B_PARTY_NAME END) as L6_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L6" THEN call_duration END) as L6_call_duration'),
                DB::raw('MAX(CASE WHEN person_level = "L7" THEN B_PARTY_NAME END) as L7_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L7" THEN call_duration END) as L7_call_duration'),
                DB::raw('MAX(CASE WHEN person_level = "L8" THEN B_PARTY_NAME END) as L8_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L8" THEN call_duration END) as L8_call_duration'),
                DB::raw('MAX(CASE WHEN person_level = "L9" THEN B_PARTY_NAME END) as L9_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L9" THEN call_duration END) as L9_call_duration'),
                DB::raw('MAX(CASE WHEN person_level = "L10" THEN B_PARTY_NAME END) as L10_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L10" THEN call_duration END) as L10_call_duration'),
                DB::raw('MAX(CASE WHEN person_level = "L11" THEN B_PARTY_NAME END) as L11_B_PARTY_NAME'),
                DB::raw('MAX(CASE WHEN person_level = "L11" THEN call_duration END) as L11_call_duration')
            )

            ->groupBy('HPSM_TT', 'Domain', 'Circle', 'Priority')
            ->orderBy('created_at', 'desc');

        if ($request->isMethod('post')) {

            if (!empty($request->domain)) {
                $filterDomainArr = $request->domain;
                $p1p2CallHistoryQuery->whereIn('Domain', $filterDomainArr);
            } else {
                $p1p2CallHistoryQuery->whereIn('Domain', $allowedDomainAccess);
            }

            if ($request->start_date && $request->end_date) {
                $p1p2CallHistoryQuery->whereBetween(DB::raw('DATE(created_at)'), [$request->start_date, $request->end_date]);
            }

            if ($request->search) {
                $this->applySearchFilterCallsReport($p1p2CallHistoryQuery, $request->search);
            }

            if (!empty($request->circle)) {
                $p1p2CallHistoryQuery->whereIn('circle', $request->circle);
            }
        } else {

            $p1p2CallHistory = $p1p2CallHistoryQuery->whereIn('Domain', $allowedDomainAccess)->whereDate('created_at', '=', now()->toDateString());
        }

        $p1p2CallHistory = $p1p2CallHistoryQuery->paginate($limit, ['*'], 'page', $page);

        $data = [
            'p1p2CallHistory' => $p1p2CallHistory,
            'domainList'  => DomainMaster::select('domain_id', 'name', 'slug')->where('status', 1)->get(),
            'circle'      => CircleMaster::where('status', 1)->select('name')->get(),
        ];

        return $this->commonController->response('success', 'All data fetched successfully!', $data, 200);
    }

    private function applySearchFilterCallsReport(&$query, $search)
    {
        $query->where(function ($q) use ($search) {
            $q->where('HPSM_TT', 'LIKE', "%{$search}%")
                ->orWhere('Domain', 'LIKE', "%{$search}%")
                ->orWhere('Circle', 'LIKE', "%{$search}%")
                ->orWhere('Priority', 'LIKE', "%{$search}%");
        });
    }

    public function callsReportExportNew(Request $request)
    {


        $start_date = $request->query('startDate');
        $end_date = $request->query('endDate');

        $search = $request->query('search');
        $circle = $request->query('circle');

        $comingDomain = $request->query('domain');
        $priority = $request->query('cat', 'p1');
        $userId = $request->query('userId');
        $assignedDomainArr = $this->findAccessedDomainList($userId);

        $priority = match ($priority) {
            'p1' => ['P1'],
            'p2' => ['P2'],
            'p1p2' => ['P1', 'P2'],
        };

        try {



            $p1p2CallHistoryQuery = P1P2_Alarm::select('id', 'MTX_UT_ID', 'MTX_HPSM_TT', 'CREATED_AT', 'Domain', 'SPAN_CIRCLE_OWNER')
                ->whereHas('p1p2CallHistory')
                ->with(['p1p2CallHistory' => function ($query) {
                    $query->select(
                        'HPSM_TT',
                        'Domain',
                        'Circle',
                        'Priority',
                        DB::raw('MAX(created_at) as created_at'),
                        DB::raw('MAX(CASE WHEN person_level = "L1" THEN B_PARTY_NAME END) as L1_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L1" THEN call_duration END) as L1_call_duration'),
                        DB::raw('MAX(CASE WHEN person_level = "L2" THEN B_PARTY_NAME END) as L2_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L2" THEN call_duration END) as L2_call_duration'),
                        DB::raw('MAX(CASE WHEN person_level = "L3" THEN B_PARTY_NAME END) as L3_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L3" THEN call_duration END) as L3_call_duration'),
                        DB::raw('MAX(CASE WHEN person_level = "L4" THEN B_PARTY_NAME END) as L4_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L4" THEN call_duration END) as L4_call_duration'),
                        DB::raw('MAX(CASE WHEN person_level = "L5" THEN B_PARTY_NAME END) as L5_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L5" THEN call_duration END) as L5_call_duration'),
                        DB::raw('MAX(CASE WHEN person_level = "L6" THEN B_PARTY_NAME END) as L6_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L6" THEN call_duration END) as L6_call_duration'),
                        DB::raw('MAX(CASE WHEN person_level = "L7" THEN B_PARTY_NAME END) as L7_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L7" THEN call_duration END) as L7_call_duration'),
                        DB::raw('MAX(CASE WHEN person_level = "L8" THEN B_PARTY_NAME END) as L8_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L8" THEN call_duration END) as L8_call_duration'),
                        DB::raw('MAX(CASE WHEN person_level = "L9" THEN B_PARTY_NAME END) as L9_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L9" THEN call_duration END) as L9_call_duration'),
                        DB::raw('MAX(CASE WHEN person_level = "L10" THEN B_PARTY_NAME END) as L10_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L10" THEN call_duration END) as L10_call_duration'),
                        DB::raw('MAX(CASE WHEN person_level = "L11" THEN B_PARTY_NAME END) as L11_B_PARTY_NAME'),
                        DB::raw('MAX(CASE WHEN person_level = "L11" THEN call_duration END) as L11_call_duration')
                    );
                }])
                ->orderBy('CREATED_AT', 'desc')
                ->get();


            // //CIRCLE FILTER
            // if (!empty($circle)) {
            //     $circleArr = $this->explodeStringfromURL($circle);
            //     $p1p2CallHistoryQuery->whereIn('SPAN_CIRCLE_OWNER', $circleArr);
            // }


            // if(!empty($comingDomain)) {
            //     $comingDomain = $this->explodeStringfromURL($comingDomain);
            //     $p1p2CallHistoryQuery->whereIn('Domain', $comingDomain);
            // }else{
            //     $p1p2CallHistoryQuery->whereIn('Domain', $assignedDomainArr);
            // }

            // if($start_date && $end_date) {

            //     $p1p2CallHistoryQuery->whereBetween(DB::raw('DATE(created_at)'), [$start_date, $end_date]);

            // }

            // $p1p2CallHistoryQuery = $p1p2CallHistoryQuery->get();
            $p1p2CallHistoryQuery = [

                'p1p2CallHistoryQuery' => $p1p2CallHistoryQuery,
                'request_body' => $request->all(),
                'assignedDomainArr' => $assignedDomainArr,
                'comingDomain' => $comingDomain,
            ];
            return $this->commonController->response('success', 'All data fetched successfully!', $p1p2CallHistoryQuery, 200);


            // if ($search){
            //     $this->applySearchFilterCallsReport($p1p2CallHistoryQuery, $request->search);
            // }



            $p1p2CallHistoryQuery = $p1p2CallHistoryQuery->get();

            return $this->commonController->response('success', 'All data fetched successfully!', $p1p2CallHistoryQuery, 200);



            $csvFileName = 'calls_report_' . date('Y-m-d') . '.csv';


            $headers = [

                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            // Return the response with appropriate headers and file content
            return response()->stream(function () use ($p1p2CallHistoryQuery) {

                $output = fopen('php://output', 'w');

                fputcsv($output, ['created_at', 'Domain', 'HPSM_TT', 'Circle', 'Priority', 'L1_B_PARTY_NAME', 'L1_call_duration', 'L2_B_PARTY_NAME', 'L2_call_duration', 'L3_B_PARTY_NAME', 'L3_call_duration', 'L4_B_PARTY_NAME', 'L4_call_duration', 'L5_B_PARTY_NAME', 'L5_call_duration', 'L6_B_PARTY_NAME', 'L6_call_duration', 'L7_B_PARTY_NAME', 'L7_call_duration', 'L8_B_PARTY_NAME', 'L8_call_duration', 'L9_B_PARTY_NAME', 'L9_call_duration', 'L10_B_PARTY_NAME', 'L10_call_duration', 'L11_B_PARTY_NAME', 'L11_call_duration']);

                foreach ($p1p2CallHistoryQuery as $row) {

                    fputcsv($output, [
                        $row->created_at,
                        $row->Domain,
                        $row->HPSM_TT,
                        $row->Circle,
                        $row->Priority,
                        $row->L1_B_PARTY_NAME,
                        $row->L1_call_duration,
                        $row->L2_B_PARTY_NAME,
                        $row->L2_call_duration,
                        $row->L3_B_PARTY_NAME,
                        $row->L3_call_duration,
                        $row->L4_B_PARTY_NAME,
                        $row->L4_call_duration,
                        $row->L5_B_PARTY_NAME,
                        $row->L5_call_duration,
                        $row->L6_B_PARTY_NAME,
                        $row->L6_call_duration,
                        $row->L7_B_PARTY_NAME,
                        $row->L7_call_duration,
                        $row->L8_B_PARTY_NAME,
                        $row->L8_call_duration,
                        $row->L9_B_PARTY_NAME,
                        $row->L9_call_duration,
                        $row->L10_B_PARTY_NAME,
                        $row->L10_call_duration,
                        $row->L11_B_PARTY_NAME,
                        $row->L11_call_duration

                    ]);
                }

                fclose($output);
            }, 200, $headers);
        } catch (\Throwable $th) {

            return $th->getMessage();
        }
    }

    //    public function callsReportExport(Request $request)
    // {
    //     $start_date = $request->query('startDate');
    //     $end_date = $request->query('endDate');
    //     $search = $request->query('search');
    //     $circle = $request->query('circle');
    //     $comingDomain = $request->query('domain');
    //     $priority = $request->query('cat', 'p1');
    //     $userId = $request->query('userId');

    //     $assignedDomainArr = $this->findAccessedDomainList($userId);
    //     $priority = match ($priority) {
    //         'p1' => ['P1'],
    //         'p2' => ['P2'],
    //         'p1p2' => ['P1', 'P2'],
    //     };

    //     try {
    //         $alarms = P1P2_Alarm::select(
    //             'id',
    //             'MTX_UT_ID',
    //             'MTX_HPSM_TT',
    //             'CREATED_AT',
    //             'Domain',
    //             'SPAN_CIRCLE_OWNER',
    //             'MTX_PRIORITY',
    //             'MTX_ALARM_START_DATE',
    //             'MTX_SERVICE_IMPACT',
    //             'MTX_HPSM_TT_CREATION_DATE',
    //             'CREATED_TIME',
    //             'MTX_ZONE',
    //             'Impact_Sms',
    //         )
    //         ->with(['p1p2CallHistory' => function ($query) {
    //             $query->select([
    //                 'SDTT_ID',
    //                 'HPSM_TT',
    //                 'Domain',
    //                 'Priority',
    //                 'person_level',
    //                 'B_PARTY_NAME',
    //                 'B_PARTY_NUMBER',
    //                 'call_duration',
    //                 'created_at',
    //                 'circle',
    //                 'desk_caller_name',
    //                 'event',
    //             ])->orderBy('created_at', 'asc');
    //         }])
    //         ->orderBy('CREATED_AT', 'DESC');

    //         // Domain filter
    //         if (!empty($comingDomain)) {
    //             $domainArr = $this->explodeStringfromURL($comingDomain);
    //             $alarms->whereIn('Domain', $domainArr);
    //         } else {
    //             $alarms->whereIn('Domain', $assignedDomainArr);
    //         }

    //         // Search filter
    //         if ($search) {
    //             $alarms->where(function ($query) use ($search) {
    //                 $query->where('MTX_UT_ID', 'LIKE', '%' . $search . '%')
    //                     ->orWhere('MTX_HPSM_TT', 'LIKE', '%' . $search . '%');
    //             });
    //         }

    //         // Circle filter
    //         if (!empty($circle)) {
    //             $circleArr = $this->explodeStringfromURL($circle);
    //             $alarms->whereIn('SPAN_CIRCLE_OWNER', $circleArr);
    //         }

    //         if (!empty($request->query('service_impact'))) {
    //             $impactArr = $this->explodeStringfromURL($request->query('service_impact'));
    //             $alarms->whereIn('MTX_SERVICE_IMPACT', $impactArr);
    //         }

    //         // Date filter
    //         if ($start_date && $end_date) {
    //             $alarms->whereBetween(DB::raw('DATE(CREATED_AT)'), [$start_date, $end_date]);
    //         }

    //         $p1p2CallHistoryQuery = $alarms->get();

    //         $csvFileName = 'calls_report_' . date('Y-m-d') . '.csv';
    //         $headers = [
    //             "Content-type" => "text/csv",
    //             "Content-Disposition" => "attachment; filename=$csvFileName",
    //             "Pragma" => "no-cache",
    //             "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
    //             "Expires" => "0"
    //         ];

    //         return response()->stream(function () use ($p1p2CallHistoryQuery) {
    //             $output = fopen('php://output', 'w');

    //             // CSV Header (same)
    //             $csvHeader = ['Domain', 'HPSM_TT', 'UT_ID', 'Down Time Start', 'Circle', 'Service Impact', 'Priority', 'HPSM Time', 'CCTT Date', 'Zone', 'Impact Sms', 'desk_caller_name', 'Call Status'];
    //             for ($i = 1; $i <= 11; $i++) {
    //                 $csvHeader[] = "Level {$i}";
    //             }
    //             fputcsv($output, $csvHeader);

    //             // CSV Rows
    //             foreach ($p1p2CallHistoryQuery as $alarm) {
    //                 $levels = [];
    //                 if ($alarm->p1p2CallHistory->isNotEmpty()) {
    //                     foreach ($alarm->p1p2CallHistory as $callRow) {
    //                         $lvl = $callRow->person_level ?? '';
    //                         if (!$lvl) continue;

    //                         if (!isset($levels[$lvl])) {
    //                             $levels[$lvl] = [
    //                                 'name' => $callRow->B_PARTY_NAME ?? '',
    //                                 'phone' => $callRow->B_PARTY_NUMBER ?? '',
    //                                 'call_duration' => $callRow->call_duration ?? '',
    //                                 'timestamps' => [],
    //                             ];
    //                         }

    //                         if ($callRow->created_at) {
    //                             $levels[$lvl]['timestamps'][] = Carbon::parse($callRow->created_at)
    //                                 ->setTimezone('Asia/Kolkata')
    //                                 ->format('d-m-Y H:i:s');
    //                         }
    //                     }
    //                 }

    //                 $base = [
    //                     $alarm->Domain,
    //                     $alarm->MTX_HPSM_TT,
    //                     $alarm->MTX_UT_ID ?? '',
    //                     $alarm->MTX_ALARM_START_DATE,
    //                     $alarm->SPAN_CIRCLE_OWNER,
    //                     $alarm->MTX_SERVICE_IMPACT,
    //                     $alarm->MTX_PRIORITY,
    //                     $alarm->MTX_HPSM_TT_CREATION_DATE,
    //                     $alarm->CREATED_TIME,
    //                     $alarm->MTX_ZONE,
    //                     $alarm->Impact_Sms,
    //                     optional($alarm->p1p2CallHistory->first())->created_at ?? null,
    //                     optional($alarm->p1p2CallHistory->first())->event ?? null,
    //                 ];

    //                 // Level 1–11 (now includes call_duration)
    //                 for ($i = 1; $i <= 11; $i++) {
    //                     $lvlKey = "L{$i}";
    //                     if (isset($levels[$lvlKey])) {
    //                         $info = $levels[$lvlKey];
    //                         $tsJoined = !empty($info['timestamps']) ? implode(' | ', $info['timestamps']) : '';
    //                         $duration = $info['call_duration'] ? trim($info['call_duration']) . ' sec' : '';
    //                         $base[] = implode(' | ', array_filter([$info['name'], $info['phone'], $duration, $tsJoined]));
    //                     } else {
    //                         $base[] = '';
    //                     }
    //                 }

    //                 fputcsv($output, $base);
    //             }

    //             fclose($output);
    //         }, 200, $headers);
    //     } catch (\Throwable $th) {
    //         return $th->getMessage();
    //     }
    // }

    public function callsReportExport(Request $request)
    {
        $start_date = $request->query('startDate');
        $end_date = $request->query('endDate');
        $search = $request->query('search');
        $circle = $request->query('circle');
        $comingDomain = $request->query('domain');
        $priority = $request->query('cat', 'p1');
        $userId = $request->query('userId');

        $assignedDomainArr = $this->findAccessedDomainList($userId);

        $priority = match ($priority) {
            'p1' => ['P1'],
            'p2' => ['P2'],
            'p1p2' => ['P1', 'P2'],
        };

        try {

            $alarms = P1P2_Alarm::select(
                'id',
                'MTX_UT_ID',
                'MTX_HPSM_TT',
                'CREATED_AT',
                'CREATED_BY',
                'Domain',
                'SPAN_CIRCLE_OWNER',
                'MTX_PRIORITY',
                'MTX_ALARM_START_DATE',
                'MTX_ALARM_END_DATE',
                'MTX_SERVICE_IMPACT',
                'MTX_HPSM_TT_CREATION_DATE',
                'CREATED_TIME',
                'MTX_ZONE',
                'Impact_Sms',
                'closure_code'
            )
                ->with(['p1p2CallHistory' => function ($query) {
                    $query->select([
                        'SDTT_ID',
                        'HPSM_TT',
                        'Domain',
                        'Priority',
                        'person_level',
                        'B_PARTY_NAME',
                        'B_PARTY_NUMBER',
                        'call_duration',
                        'created_at',
                        'circle',
                        'desk_caller_name',
                        'event',
                        // added pickup times for export
                        'agent_pickup_time',
                        'caller_pickup_time',
                    ])->orderBy('created_at', 'asc');
                }])
                ->orderBy('CREATED_AT', 'DESC');

            // Domain filter
            if (!empty($comingDomain)) {
                $domainArr = $this->explodeStringfromURL($comingDomain);
                $alarms->whereIn('Domain', $domainArr);
            } else {
                $alarms->whereIn('Domain', $assignedDomainArr);
            }

            // Search
            if ($search) {
                $alarms->where(function ($q) use ($search) {
                    $q->where('MTX_UT_ID', 'LIKE', "%$search%")
                        ->orWhere('MTX_HPSM_TT', 'LIKE', "%$search%");
                });
            }

            // Circle Filter
            if (!empty($circle)) {
                $circleArr = $this->explodeStringfromURL($circle);
                $alarms->whereIn('SPAN_CIRCLE_OWNER', $circleArr);
            }

            // Service Impact
            if (!empty($request->query('service_impact'))) {
                $impactArr = $this->explodeStringfromURL($request->query('service_impact'));
                $alarms->whereIn('MTX_SERVICE_IMPACT', $impactArr);
            }

            // Date filter
            if ($start_date && $end_date) {
                $alarms->whereBetween(DB::raw('DATE(CREATED_AT)'), [$start_date, $end_date]);
            }

            $p1p2CallHistoryQuery = $alarms->get();

            $csvFileName = 'calls_report_' . date('Y-m-d') . '.csv';

            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            return response()->stream(function () use ($p1p2CallHistoryQuery) {
                $output = fopen('php://output', 'w');

                // CSV Header
                $csvHeader = [
                    'Domain',
                    'HPSM_TT',
                    'UT_ID',
                    'Down Time Start',
                    'UP Time',
                    'Circle',
                    'Service Impact',
                    'Priority',
                    'HPSM Time',
                    'CCTT Date',
                    'Zone',
                    'Impact Sms',
                    'Created By',
                    'Call Int. Time',

                    // 'Call Status',
                    'Call Attempts',
                    'Last Call Attempt Time',
                    'Within SLA Meet',
                    'Closure Code'
                ];

                for ($i = 1; $i <= 14; $i++) {
                    $csvHeader[] = "Level {$i}";
                }

                fputcsv($output, $csvHeader);

                // CSV Rows
                foreach ($p1p2CallHistoryQuery as $alarm) {

                    // Prepare level wise structure
                    $levels = [];
                    if ($alarm->p1p2CallHistory->isNotEmpty()) {
                        foreach ($alarm->p1p2CallHistory as $callRow) {
                            $lvl = $callRow->person_level ?? '';
                            if (!$lvl) continue;

                            if (!isset($levels[$lvl])) {
                                $levels[$lvl] = [
                                    'name' => $callRow->B_PARTY_NAME ?? '',
                                    'phone' => $callRow->B_PARTY_NUMBER ?? '',
                                    // keep last-known call_duration here too (may be overwritten by last callRow)
                                    'call_duration' => $callRow->call_duration ?? '',
                                    'timestamps' => [],
                                ];
                            } else {
                                // update call_duration to latest seen for level (since loop is asc, this will end up as last)
                                $levels[$lvl]['call_duration'] = $callRow->call_duration ?? $levels[$lvl]['call_duration'];
                            }

                            if ($callRow->created_at) {
                                $levels[$lvl]['timestamps'][] = Carbon::parse($callRow->created_at)
                                    ->setTimezone('Asia/Kolkata')
                                    ->format('d-m-Y H:i:s');
                            }
                        }
                    }


                    $isUnder20Min = '-';

                    $callHistories = $alarm->p1p2CallHistory;

                    $totalCallCount = $callHistories->count();

                    if ($totalCallCount > 0) {

                        $firstCall = $callHistories->first();
                        $lastCall = $callHistories->last();

                        $requiredLevels = $alarm->MTX_PRIORITY === 'P1'
                            ? range(1, 14)
                            : ($alarm->MTX_PRIORITY === 'P2' ? [1, 2, 3, 5] : []);

                        $normalizedHitLevels = [];
                        $hasConnectedCallWithin20Min = false;
                        $hasAnyRequiredLevelWithin20Min = false;
                        $hasAnyRequiredLevel = false;

                        foreach ($callHistories as $historyRow) {

                            $rawLevel = strtoupper(trim((string)$historyRow->person_level));
                            if (!$rawLevel) continue;

                            preg_match('/\d+/', $rawLevel, $levelMatch);

                            if (!empty($levelMatch[0])) {

                                $levelNo = (int)$levelMatch[0];
                                $normalizedHitLevels[$levelNo] = true;

                                if (in_array($levelNo, $requiredLevels, true)) {

                                    $hasAnyRequiredLevel = true;

                                    if (!empty($historyRow->created_at)) {

                                        $alarmCreatedAt = Carbon::parse($alarm->CREATED_AT);
                                        $historyCreatedAt = Carbon::parse($historyRow->created_at);

                                        $diff = $historyCreatedAt->diffInMinutes($alarmCreatedAt);

                                        if ($diff < 20) {

                                            $hasAnyRequiredLevelWithin20Min = true;

                                            $eventText = strtolower(trim((string)$historyRow->event));
                                            if (str_contains($eventText, 'connect')) {
                                                $hasConnectedCallWithin20Min = true;
                                            }
                                        }
                                    }
                                }
                            }
                        }

                        $createdAt = Carbon::parse($alarm->CREATED_AT);
                        $callCreatedAt = Carbon::parse($firstCall->created_at);
                        $diffInMinutes = $callCreatedAt->diffInMinutes($createdAt);

                        $isWithin20Min = $diffInMinutes < 20;

                        $hasAllRequiredLevels = true;
                        foreach ($requiredLevels as $requiredLevel) {
                            if (empty($normalizedHitLevels[$requiredLevel])) {
                                $hasAllRequiredLevels = false;
                                break;
                            }
                        }

                        if ($alarm->MTX_PRIORITY === 'P1') {
                            $isUnder20Min = ($isWithin20Min && $hasAllRequiredLevels) ? 'Yes' : 'No';
                        } elseif ($alarm->MTX_PRIORITY === 'P2') {
                            $isUnder20Min = (($hasAnyRequiredLevel && $hasAnyRequiredLevelWithin20Min) || $hasConnectedCallWithin20Min) ? 'Yes' : 'No';
                        } else {
                            $isUnder20Min = $isWithin20Min ? 'Yes' : 'No';
                        }
                    }

                    $event = optional($alarm->p1p2CallHistory->first())->event;

                    if (is_null($event)) {
                        // DB me NULL = Not Connected
                        $base[] = "Not Connected";
                    } elseif ($event === "") {
                        // Empty string = "-"
                        $base[] = "-";
                    } else {
                        // Actual event value
                        $base[] = $event;
                    }
                    // 🔹 SAFE ADDITION - Last Call Attempt Time

                    $maxCall = null;
                    $maxDuration = -1;

                    // foreach ($alarm->p1p2CallHistory as $call) {

                    //     $raw = strtolower(trim((string)($call->call_duration ?? '')));

                    //     $seconds = 0;

                    //     // Minutes extract
                    //     if (preg_match('/(\d+)\s*min/', $raw, $m)) {
                    //         $seconds += ((int)$m[1]) * 60;
                    //     }

                    //     // Seconds extract
                    //     if (preg_match('/(\d+)\s*sec/', $raw, $s)) {
                    //         $seconds += (int)$s[1];
                    //     }

                    //     // fallback (only number)
                    //     if ($seconds == 0 && preg_match('/\d+/', $raw, $n)) {
                    //         $seconds = (int)$n[0];
                    //     }

                    //     if ($seconds > $maxDuration) {
                    //         $maxDuration = $seconds;
                    //         $maxCall = $call;
                    //     }
                    // }

                    $lastCall = $alarm->p1p2CallHistory
                        ->sortByDesc('created_at')
                        ->first();

                    $lastCallTime = $lastCall && $lastCall->created_at
                        ? Carbon::parse($lastCall->created_at)
                        ->setTimezone('Asia/Kolkata')
                        ->format('d-m-Y H:i:s')
                        : '-';


                    $base = [
                        $alarm->Domain,
                        $alarm->MTX_HPSM_TT,
                        $alarm->MTX_UT_ID ?? '',
                        $alarm->MTX_ALARM_START_DATE,
                        $alarm->MTX_ALARM_END_DATE,
                        $alarm->SPAN_CIRCLE_OWNER,
                        $alarm->MTX_SERVICE_IMPACT,
                        $alarm->MTX_PRIORITY,
                        $alarm->MTX_HPSM_TT_CREATION_DATE,
                        $alarm->CREATED_TIME,
                        $alarm->MTX_ZONE,
                        $alarm->Impact_Sms,
                        $alarm->CREATED_BY,
                        optional($alarm->p1p2CallHistory->first())->created_at ?? '-',
                        // optional($alarm->p1p2CallHistory->first())->event ?? '-',
                        $alarm->p1p2CallHistory->count(),
                        $lastCallTime,
                        $isUnder20Min,
                        $alarm->closure_code,

                    ];

                    // ---------------------------
                    // LEVEL 1 to 11 PROCESSING  
                    // ---------------------------
                    // ---------------------------
                    // LEVEL 1 to 11 PROCESSING  
                    // ---------------------------
                    for ($i = 1; $i <= 14; $i++) {

                        $lvlKey = "L{$i}";

                        $callRowsForLevel = $alarm->p1p2CallHistory->where('person_level', $lvlKey);

                        if ($callRowsForLevel->isEmpty()) {
                            $base[] = "-";
                            continue;
                        }

                        $combined = [];

                        foreach ($callRowsForLevel as $row) {

                            // Duration
                            $rawDuration = trim((string)($row->call_duration ?? ''));
                            $durationNum = preg_replace('/[^0-9]/', '', $rawDuration);
                            $duration = $durationNum !== '' ? (int)$durationNum : 0;

                            $status = $duration > 0 ? "Received" : "Not Received";
                            $durationText = $duration . " Sec";

                            // Call Time
                            $ts = $row->created_at
                                ? Carbon::parse($row->created_at)->setTimezone('Asia/Kolkata')->format('d-m-Y H:i:s')
                                : '';

                            // ✅ First Call Attempt (agent_pickup_time)
                            $firstAttempt = $row->agent_pickup_time
                                ? Carbon::parse($row->agent_pickup_time)->setTimezone('Asia/Kolkata')->format('d-m-Y H:i:s')
                                : '-';

                            // ✅ Last Call Attempt (caller_pickup_time)
                            $lastAttempt = $row->caller_pickup_time
                                ? Carbon::parse($row->caller_pickup_time)->setTimezone('Asia/Kolkata')->format('d-m-Y H:i:s')
                                : '-';

                            $combined[] = implode(" | ", [
                                $row->B_PARTY_NAME,
                                $durationText,
                                $row->B_PARTY_NUMBER,
                                $ts,
                                "Status: $status",
                                "First Attempt: $firstAttempt",
                                "Last Attempt: $lastAttempt"
                            ]);
                        }

                        $base[] = implode(" || ", $combined);
                    }

                    fputcsv($output, $base);
                }

                fclose($output);
            }, 200, $headers);
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }


    // public function callsReportMarchToOctExport(Request $request)
    // {
    //     try {

    //         /* ============================
    //          * FIXED DATE RANGE
    //          * ============================ */
    //         $year = 2025;
    //         $startDate = Carbon::create($year, 3, 1)->toDateString();
    //         $endDate   = Carbon::create($year, 10, 31)->toDateString();

    //         /* ============================
    //          * ALARM TABLES
    //          * ============================ */
    //         $tables = [

    //             'p1p2_alarms_tbl_2May',

    //         ];

    //         $columns = [
    //             'id',
    //             'MTX_UT_ID',
    //             'MTX_HPSM_TT',
    //             'CREATED_AT',
    //             'CREATED_BY',
    //             'Domain',
    //             'SPAN_CIRCLE_OWNER',
    //             'MTX_PRIORITY',
    //             'MTX_ALARM_START_DATE',
    //             'MTX_ALARM_END_DATE',
    //             'MTX_SERVICE_IMPACT',
    //             'MTX_HPSM_TT_CREATION_DATE',
    //             'CREATED_TIME',
    //             'MTX_ZONE',
    //             'Impact_Sms',
    //         ];

    //         /* ============================
    //          * UNION QUERY
    //          * ============================ */
    //         $query = null;

    //         foreach ($tables as $table) {
    //             $q = DB::table($table)
    //                 ->select($columns)
    //                 ->whereBetween(DB::raw('DATE(CREATED_AT)'), [$startDate, $endDate]);

    //             $query = $query ? $query->unionAll($q) : $q;
    //         }

    //         $alarms = collect(
    //             DB::query()
    //                 ->fromSub($query, 'alarms')
    //                 ->orderBy('CREATED_AT', 'DESC')
    //                 ->get()
    //         );

    //         /* ============================
    //          * FETCH CALL HISTORY (HPSM_TT MATCH)
    //          * ============================ */
    //         $hpsmTtList = $alarms
    //             ->pluck('MTX_HPSM_TT')
    //             ->filter()
    //             ->unique()
    //             ->toArray();

    //         $callHistory = DB::table('p1p2_call_history')->select(
    //                 'HPSM_TT',
    //                 'Domain',
    //                 'Priority',
    //                 'person_level',
    //                 'B_PARTY_NAME',
    //                 'B_PARTY_NUMBER',
    //                 'call_duration',
    //                 'created_at',
    //                 'event'
    //             )
    //             ->whereIn('HPSM_TT', $hpsmTtList)
    //             ->orderBy('created_at', 'asc')
    //             ->get()
    //             ->groupBy('HPSM_TT');

    //         /* ============================
    //          * ATTACH CALL HISTORY TO ALARMS
    //          * ============================ */
    //         $alarms = $alarms->map(function ($alarm) use ($callHistory) {
    //             $alarm->p1p2CallHistory = $callHistory[$alarm->MTX_HPSM_TT] ?? collect();
    //             return $alarm;
    //         });

    //         /* ============================
    //          * CSV CONFIG
    //          * ============================ */
    //         $fileName = 'calls_report_march_to_oct_2025.csv';

    //         $headers = [
    //             "Content-type"        => "text/csv",
    //             "Content-Disposition" => "attachment; filename=$fileName",
    //             "Pragma"              => "no-cache",
    //             "Cache-Control"       => "must-revalidate",
    //             "Expires"             => "0",
    //         ];

    //         return response()->stream(function () use ($alarms) {

    //             $output = fopen('php://output', 'w');

    //             /* ============================
    //              * CSV HEADER
    //              * ============================ */
    //             $csvHeader = [
    //                 'Domain',
    //                 'HPSM_TT',
    //                 'UT_ID',
    //                 'Down Time Start',
    //                 'UP Time',
    //                 'Circle',
    //                 'Service Impact',
    //                 'Priority',
    //                 'HPSM Time',
    //                 'CCTT Date',
    //                 'Zone',
    //                 'Impact Sms',
    //                 'Created By',
    //                 'Call Int. Time',
    //                 'Call Attempts',
    //             ];

    //             for ($i = 1; $i <= 14; $i++) {
    //                 $csvHeader[] = "Level {$i}";
    //             }

    //             fputcsv($output, $csvHeader);

    //             /* ============================
    //              * CSV ROWS
    //              * ============================ */
    //             foreach ($alarms as $alarm) {

    //                 // ❗ optional: skip alarms without call history
    //                 if ($alarm->p1p2CallHistory->isEmpty()) {
    //                     continue;
    //                 }

    //                 $base = [
    //                     $alarm->Domain,
    //                     $alarm->MTX_HPSM_TT,
    //                     $alarm->MTX_UT_ID ?? '',
    //                     $alarm->MTX_ALARM_START_DATE,
    //                     $alarm->MTX_ALARM_END_DATE,
    //                     $alarm->SPAN_CIRCLE_OWNER,
    //                     $alarm->MTX_SERVICE_IMPACT,
    //                     $alarm->MTX_PRIORITY,
    //                     $alarm->MTX_HPSM_TT_CREATION_DATE,
    //                     $alarm->CREATED_TIME,
    //                     $alarm->MTX_ZONE,
    //                     $alarm->Impact_Sms,
    //                     $alarm->CREATED_BY,
    //                     optional($alarm->p1p2CallHistory->first())->created_at ?? '-',
    //                     $alarm->p1p2CallHistory->count(),
    //                 ];

    //                 for ($i = 1; $i <= 14; $i++) {

    //                     $lvlKey = "L{$i}";
    //                     $rows = $alarm->p1p2CallHistory->where('person_level', $lvlKey);

    //                     if ($rows->isEmpty()) {
    //                         $base[] = '-';
    //                         continue;
    //                     }

    //                     $combined = [];

    //                     foreach ($rows as $row) {

    //                         $durationNum = preg_replace('/[^0-9]/', '', $row->call_duration ?? '');
    //                         $duration = $durationNum !== '' ? (int)$durationNum : 0;
    //                         $status = $duration > 0 ? 'Received' : 'Not Received';

    //                         $combined[] = implode(' | ', [
    //                             $row->B_PARTY_NAME,
    //                             $duration . ' Sec',
    //                             $row->B_PARTY_NUMBER,
    //                             optional($row->created_at)->format('d-m-Y H:i:s'),
    //                             "Status: {$status}",
    //                         ]);
    //                     }

    //                     $base[] = implode(' || ', $combined);
    //                 }

    //                 fputcsv($output, $base);
    //             }

    //             fclose($output);

    //         }, 200, $headers);

    //     } catch (\Throwable $e) {
    //         return response()->json(['error' => $e->getMessage()], 500);
    //     }
    // }
    public function callsReportMarchToOctExport(Request $request)
    {
        try {

            /* ============================
         * FIXED DATE RANGE
         * ============================ */
            $year = 2025;
            $startDate = Carbon::create($year, 3, 1)->toDateString();
            $endDate   = Carbon::create($year, 10, 31)->toDateString();

            /* ============================
         * ALARM TABLES
         * ============================ */
            $tables = [

                'p1p2_alarms_tbl_8_sep',
                'p1p2_alarms_tbl',

            ];

            $columns = [
                'id',
                'MTX_UT_ID',
                'MTX_HPSM_TT',
                'CREATED_AT',
                'CREATED_BY',
                'Domain',
                'SPAN_CIRCLE_OWNER',
                'MTX_PRIORITY',
                'MTX_ALARM_START_DATE',
                'MTX_ALARM_END_DATE',
                'MTX_SERVICE_IMPACT',
                'MTX_HPSM_TT_CREATION_DATE',
                'CREATED_TIME',
                'MTX_ZONE',
                'Impact_Sms',
            ];

            /* ============================
         * UNION ALL ALARM TABLES
         * ============================ */
            $query = null;

            foreach ($tables as $table) {
                $q = DB::table($table)
                    ->select($columns)
                    ->whereBetween(DB::raw('DATE(CREATED_AT)'), [$startDate, $endDate]);

                $query = $query ? $query->unionAll($q) : $q;
            }

            $alarms = collect(
                DB::query()
                    ->fromSub($query, 'alarms')
                    ->orderBy('CREATED_AT', 'DESC')
                    ->get()
            );

            if ($alarms->isEmpty()) {
                return response()->json(['error' => 'No alarm data found'], 404);
            }

            /* ============================
         * HPSM_TT LIST
         * ============================ */
            $hpsmTtList = $alarms
                ->pluck('MTX_HPSM_TT')
                ->filter()
                ->unique()
                ->values();

            /* ============================
         * FETCH CALL HISTORY (CHUNKED)
         * ============================ */
            $callHistory = collect();

            $hpsmTtList->chunk(500)->each(function ($chunk) use (&$callHistory) {

                $records = DB::table('p1p2_call_history')->select(
                    'HPSM_TT',
                    'Domain',
                    'Priority',
                    'person_level',
                    'B_PARTY_NAME',
                    'B_PARTY_NUMBER',
                    'call_duration',
                    'created_at',
                    'event'
                )
                    ->whereIn('HPSM_TT', $chunk->toArray())
                    ->orderBy('created_at', 'asc')
                    ->get();

                $callHistory = $callHistory->merge($records);
            });

            $callHistory = $callHistory->groupBy('HPSM_TT');

            /* ============================
         * ATTACH CALL HISTORY
         * ============================ */
            $alarms = $alarms->map(function ($alarm) use ($callHistory) {
                $alarm->p1p2CallHistory = $callHistory[$alarm->MTX_HPSM_TT] ?? collect();
                return $alarm;
            });

            /* ============================
         * CSV HEADERS
         * ============================ */
            $fileName = 'calls_report_march_to_oct_2025.csv';

            $headers = [
                'Content-Type'        => 'text/csv',
                'Content-Disposition' => "attachment; filename={$fileName}",
                'Pragma'              => 'no-cache',
                'Cache-Control'       => 'must-revalidate',
                'Expires'             => '0',
            ];

            return response()->stream(function () use ($alarms) {

                $output = fopen('php://output', 'w');

                /* ============================
             * CSV HEADER ROW
             * ============================ */
                $csvHeader = [
                    'Domain',
                    'HPSM_TT',
                    'UT_ID',
                    'Down Time Start',
                    'UP Time',
                    'Circle',
                    'Service Impact',
                    'Priority',
                    'HPSM Time',
                    'CCTT Date',
                    'Zone',
                    'Impact Sms',
                    'Created By',
                    'Call Int. Time',
                    'Call Attempts',
                ];

                for ($i = 1; $i <= 14; $i++) {
                    $csvHeader[] = "Level {$i}";
                }

                fputcsv($output, $csvHeader);

                /* ============================
             * CSV DATA ROWS
             * ============================ */
                foreach ($alarms as $alarm) {

                    // ❗ Skip alarms without matching call history
                    if ($alarm->p1p2CallHistory->isEmpty()) {
                        continue;
                    }

                    $base = [
                        $alarm->Domain,
                        $alarm->MTX_HPSM_TT,
                        $alarm->MTX_UT_ID ?? '',
                        $alarm->MTX_ALARM_START_DATE,
                        $alarm->MTX_ALARM_END_DATE,
                        $alarm->SPAN_CIRCLE_OWNER,
                        $alarm->MTX_SERVICE_IMPACT,
                        $alarm->MTX_PRIORITY,
                        $alarm->MTX_HPSM_TT_CREATION_DATE,
                        $alarm->CREATED_TIME,
                        $alarm->MTX_ZONE,
                        $alarm->Impact_Sms,
                        $alarm->CREATED_BY,
                        optional($alarm->p1p2CallHistory->first())->created_at ?? '-',
                        $alarm->p1p2CallHistory->count(),
                    ];

                    for ($i = 1; $i <= 14; $i++) {

                        $lvlKey = "L{$i}";
                        $rows = $alarm->p1p2CallHistory->where('person_level', $lvlKey);

                        if ($rows->isEmpty()) {
                            $base[] = '-';
                            continue;
                        }

                        $combined = [];

                        foreach ($rows as $row) {

                            $durationNum = preg_replace('/[^0-9]/', '', $row->call_duration ?? '');
                            $duration = $durationNum !== '' ? (int)$durationNum : 0;
                            $status = $duration > 0 ? 'Received' : 'Not Received';

                            $combined[] = implode(' | ', [
                                $row->B_PARTY_NAME,
                                $duration . ' Sec',
                                $row->B_PARTY_NUMBER,
                                optional($row->created_at)->format('d-m-Y H:i:s'),
                                "Status: {$status}",
                            ]);
                        }

                        $base[] = implode(' || ', $combined);
                    }

                    fputcsv($output, $base);
                }

                fclose($output);
            }, 200, $headers);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => $e->getMessage()
            ], 500);
        }
    }




    public function fsnReport(Request $request)
    {
        $query = DB::table('p1p2_fsn_update_incident');

        if ($request->filled('start_date') && $request->filled('end_date')) {

            $startDate = Carbon::parse($request->start_date)
                ->startOfDay(); // 00:00:00

            $endDate   = Carbon::parse($request->end_date)
                ->endOfDay();   // 23:59:59

            $query->whereBetween('created_at', [$startDate, $endDate]);
        }

        $data = $query->orderBy('id', 'desc')
            ->paginate($request->get('limit', 20));

        return response()->json([
            'status' => true,
            'data'   => $data
        ]);
    }




    public function exportFsnReport(Request $request)
    {
        $query = DB::table('p1p2_fsn_update_incident');

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $data = $query->get();

        $csvFileName = 'FSN-report-' . date('Y-m-d') . '.csv';

        $headers = [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename=$csvFileName",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        return response()->stream(function () use ($data) {
            $output = fopen('php://output', 'w');

            fputcsv($output, ['S/N', 'hpsm_tt', 'fsn_tt_id', 'fsn_incident_id', 'common_section', 'p1p2_ticket_priority', 'down_time', 'circle', 'created_by']);

            foreach ($data as $index => $row) {
                fputcsv($output, [
                    $index + 1,
                    $row->hpsm_tt ?? '-',
                    $row->fsn_tt_id ?? '-',
                    $row->fsn_incident_id ?? '-',
                    $row->common_section ?? '-',
                    $row->p1p2_ticket_priority ?? '-',
                    $row->down_time ?? '-',
                    $row->circle ?? '-',
                    $row->created_by ?? '-'
                ]);
            }

            fclose($output);
        }, 200, $headers);
    }


    public function usersWiseCallReportAPI(Request $request)
    {
        $page = max(1, (int)$request->page ?? 1);
        $limit = max(1, (int)$request->limit ?? 100);

        $startDate = $request->start_date ?? date('Y-m-d');
        $endDate   = $request->end_date ?? date('Y-m-d');
        $search    = $request->search;

        // =========================
        // MAIN QUERY (PURE USER WISE)
        // =========================
        $query = DB::table('p1p2_call_history as ch')

            ->leftJoin('p1p2_alarms_tbl as al', 'ch.SDTT_ID', '=', 'al.MTX_UT_ID')
            ->select(
                'ch.B_PARTY_NAME as User_Name',

                // ✅ HPSM_TT COUNT (from alarms table)


                DB::raw("COUNT(DISTINCT al.MTX_HPSM_TT) as Count_of_TT"),


                // ✅ TOTAL ATTEMPT
                DB::raw('COUNT(*) as Total_Calls_Attempted'),

                // ✅ RECEIVED
                DB::raw('SUM(CASE WHEN ch.call_duration > 0 THEN 1 ELSE 0 END) as Total_Calls_Received')
            )
            ->whereRaw("TRIM(UPPER(ch.Domain)) = 'RAN'");

        // DATE FILTER
        if (!empty($startDate) && !empty($endDate)) {
            $query->whereBetween(DB::raw('DATE(ch.created_at)'), [$startDate, $endDate]);
        }

        // SEARCH
        if (!empty($search)) {
            $query->where('ch.B_PARTY_NAME', 'LIKE', "%{$search}%");
        }

        // ✅ ONLY USER GROUPING
        $query->groupBy('ch.B_PARTY_NAME');

        // =========================
        // PAGINATION (AFTER GROUP)
        // =========================
        $final = DB::table(DB::raw("({$query->toSql()}) as sub"))
            ->mergeBindings($query);

        $total = $final->count();

        $data = $final
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'userWiseCallReport' => $data,
                'pagination' => [
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit
                ]
            ]
        ]);
    }
    
    public function exportUsersWiseCallReport(Request $request)
    {
        $startDate = !empty($request->start_date) ? $request->start_date : date('Y-m-d');
        $endDate   = !empty($request->end_date) ? $request->end_date : date('Y-m-d');
        $search    = $request->search;

        // =========================
        // ✅ DETAIL QUERY (WITH DATE)
        // =========================
        $query = DB::table('p1p2_call_history as ch')
    ->leftJoin('p1p2_alarms_tbl as al', 'ch.HPSM_TT', '=', 'al.MTX_HPSM_TT')
    ->select(
        // 👉 USER_ID & NAME merge
        DB::raw('GROUP_CONCAT(DISTINCT ch.USER_ID) as USER_ID'),
        DB::raw('GROUP_CONCAT(DISTINCT ch.B_PARTY_NAME) as User_Name'),

        'ch.Domain',
        DB::raw('GROUP_CONCAT(DISTINCT ch.person_level) as Level'),
        DB::raw('DATE(ch.created_at) as Date'),
        'ch.HPSM_TT',

        DB::raw('MAX(al.MTX_PRIORITY) as MTX_PRIORITY'),

        DB::raw("CASE 
            WHEN SUM(CASE WHEN ch.event IS NOT NULL AND TRIM(ch.event) != '' THEN 1 ELSE 0 END) > 0 
            THEN 'CONNECTED'
            ELSE 'NOT CONNECTED'
        END as Connection_Status"),

        DB::raw('COUNT(DISTINCT ch.call_history_id) as Total_Calls_Attempted'),

        DB::raw('COUNT(DISTINCT CASE WHEN ch.call_duration > 0 THEN ch.call_history_id END) as Total_Calls_Received'),

        DB::raw('COUNT(DISTINCT CASE WHEN ch.call_duration = 0 OR ch.call_duration IS NULL THEN ch.call_history_id END) as Total_Calls_Not_Received')
    )
    ->whereRaw("TRIM(UPPER(ch.Domain)) = 'RAN'");


// 📅 Date filter
if (!empty($startDate) && !empty($endDate)) {
    $query->whereBetween(DB::raw('DATE(ch.created_at)'), [$startDate, $endDate]);
}

// 🔍 Search
if (!empty($search)) {
    $query->where(function ($q) use ($search) {
        $q->where('ch.B_PARTY_NAME', 'LIKE', "%{$search}%")
            ->orWhere('ch.USER_ID', 'LIKE', "%{$search}%")
            ->orWhere('ch.HPSM_TT', 'LIKE', "%{$search}%");
    });
}


// ✅ FINAL GROUP BY (USER_ID hata diya)
$query->groupBy(
    'ch.HPSM_TT',
    'ch.Domain',
    DB::raw('DATE(ch.created_at)')
);

$data = $query->get();

        // =========================
        // ✅ SUMMARY QUERY (WITH DATE)
        // =========================
        $summaryQuery = DB::table('p1p2_call_history as ch')
            ->leftJoin('p1p2_alarms_tbl as al', 'ch.SDTT_ID', '=', 'al.MTX_UT_ID')
            ->select(
                'ch.B_PARTY_NAME as User_Name',
                'ch.Domain',
                'ch.person_level as Level',
                DB::raw('DATE(ch.created_at) as Date'),
                DB::raw('COUNT(*) as Total_Calls_Attempted'),

                DB::raw("COUNT(DISTINCT al.MTX_HPSM_TT) as Count_of_TT")
            )
            ->whereRaw("TRIM(UPPER(ch.Domain)) = 'RAN'");

        if (!empty($startDate) && !empty($endDate)) {
            $summaryQuery->whereBetween(DB::raw('DATE(ch.created_at)'), [$startDate, $endDate]);
        }

        if (!empty($search)) {
            $summaryQuery->where(function ($q) use ($search) {
                $q->where('ch.B_PARTY_NAME', 'LIKE', "%{$search}%")
                    ->orWhere('ch.USER_ID', 'LIKE', "%{$search}%")
                    ->orWhere('ch.HPSM_TT', 'LIKE', "%{$search}%");
            });
        }

        $summaryQuery->groupBy(
            'ch.B_PARTY_NAME',
            'ch.Domain',
            'ch.person_level',
            DB::raw('DATE(ch.created_at)')
        );

        $summaryData = $summaryQuery->get();

        // =========================
        // ✅ FRONTEND QUERY
        // =========================
        $frontQuery = DB::table('p1p2_call_history as ch')
            ->leftJoin('p1p2_alarms_tbl as al', 'ch.SDTT_ID', '=', 'al.MTX_UT_ID')
            ->select(
                'ch.B_PARTY_NAME as User_Name',

                // ✅ FIXED (no duplicate count)
                DB::raw("COUNT(DISTINCT al.MTX_HPSM_TT) as Count_TT_Priority"),

                DB::raw('COUNT(*) as Total_Calls_Attempted'),

                DB::raw('SUM(CASE WHEN ch.call_duration > 0 THEN 1 ELSE 0 END) as Total_Calls_Received')
            )
            ->whereRaw("TRIM(UPPER(ch.Domain)) = 'RAN'")
            ->groupBy('ch.B_PARTY_NAME');

        if (!empty($startDate) && !empty($endDate)) {
            $frontQuery->whereBetween(DB::raw('DATE(ch.created_at)'), [$startDate, $endDate]);
        }

        if (!empty($search)) {
            $frontQuery->where(function ($q) use ($search) {
                $q->where('ch.B_PARTY_NAME', 'LIKE', "%{$search}%")
                    ->orWhere('ch.USER_ID', 'LIKE', "%{$search}%")
                    ->orWhere('ch.HPSM_TT', 'LIKE', "%{$search}%");
            });
        }

        $frontQuery->groupBy('ch.B_PARTY_NAME');
        $frontData = $frontQuery->get();

        // =========================
        // ✅ EXCEL DOWNLOAD
        // =========================
        $filename = "callee_response_report_" . date('Ymd_His') . ".xls";

        header("Content-Type: application/vnd.ms-excel");
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header("Pragma: no-cache");
        header("Expires: 0");

        echo '<?xml version="1.0" encoding="UTF-8"?>';
        echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
        xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';

        // =========================
        // 🟢 SHEET 1: REPORT
        // =========================
        echo '<Worksheet ss:Name="Report"><Table>';

        echo '<Row>';
        $headers = ['USER_ID', 'User_Name', 'Domain', 'Level', 'Date', 'Incident TT', 'TT Priority', 'Total Calls Attempted', 'Total Calls Received', 'Total Calls Not Received', 'Connection Status'];
        foreach ($headers as $h) {
            echo "<Cell><Data ss:Type=\"String\">{$h}</Data></Cell>";
        }
        echo '</Row>';

        foreach ($data as $row) {
            echo '<Row>';
            echo "<Cell><Data ss:Type=\"String\">{$row->USER_ID}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->User_Name}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->Domain}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->Level}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->Date}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->HPSM_TT}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->MTX_PRIORITY}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"Number\">{$row->Total_Calls_Attempted}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"Number\">{$row->Total_Calls_Received}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"Number\">{$row->Total_Calls_Not_Received}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->Connection_Status}</Data></Cell>";
            echo '</Row>';
        }

        echo '</Table></Worksheet>';

        // =========================
        // 🟢 SHEET 2: SUMMARY
        // =========================
        echo '<Worksheet ss:Name="Summary"><Table>';

        echo '<Row>';
        $headers = ['User Name', 'Domain', 'Level', 'Date', 'Total Calls Attempted', 'Count of TT'];
        foreach ($headers as $h) {
            echo "<Cell><Data ss:Type=\"String\">{$h}</Data></Cell>";
        }
        echo '</Row>';

        foreach ($summaryData as $row) {
            echo '<Row>';
            echo "<Cell><Data ss:Type=\"String\">{$row->User_Name}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->Domain}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->Level}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->Date}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"Number\">{$row->Total_Calls_Attempted}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"Number\">{$row->Count_of_TT}</Data></Cell>";
            echo '</Row>';
        }

        echo '</Table></Worksheet>';

        // =========================
        // 🟢 SHEET 3: FRONTEND SUMMARY + GRAND TOTAL
        // =========================
        echo '<Worksheet ss:Name="Frontend_Summary"><Table>';

        echo '<Row>';
        $headers = ['S/N', 'User Name', 'Count of TT', 'Total Calls Attempts', 'Sum of Total Call Received'];
        foreach ($headers as $h) {
            echo "<Cell><Data ss:Type=\"String\">{$h}</Data></Cell>";
        }
        echo '</Row>';

        $sn = 1;
        $total_tt = 0;
        $total_attempt = 0;
        $total_received = 0;

        foreach ($frontData as $row) {
            echo '<Row>';
            echo "<Cell><Data ss:Type=\"Number\">{$sn}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"String\">{$row->User_Name}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"Number\">{$row->Count_TT_Priority}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"Number\">{$row->Total_Calls_Attempted}</Data></Cell>";
            echo "<Cell><Data ss:Type=\"Number\">{$row->Total_Calls_Received}</Data></Cell>";
            echo '</Row>';

            $total_tt += $row->Count_TT_Priority;
            $total_attempt += $row->Total_Calls_Attempted;
            $total_received += $row->Total_Calls_Received;

            $sn++;
        }

        echo '<Row>';
        echo "<Cell></Cell>";
        echo "<Cell><Data ss:Type=\"String\">Grand Total</Data></Cell>";
        echo "<Cell><Data ss:Type=\"Number\">{$total_tt}</Data></Cell>";
        echo "<Cell><Data ss:Type=\"Number\">{$total_attempt}</Data></Cell>";
        echo "<Cell><Data ss:Type=\"Number\">{$total_received}</Data></Cell>";
        echo '</Row>';

        echo '</Table></Worksheet>';

        echo '</Workbook>';
        exit;
    }
}

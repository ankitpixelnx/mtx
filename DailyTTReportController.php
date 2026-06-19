<?php

namespace App\Http\Controllers\Api\Reports;

use App\Http\Controllers\Api\Common\CommonController;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use App\Traits\CommonTrait;
use App\Models\Alarm\MTX_Alarm;
use App\Models\Alarm\ChildAlarms;
use App\Models\Esclation\Esclation;
use File;
use App\Http\Helpers\CustomHelpers;
use Illuminate\Support\Facades\Http;
use App\Models\Masters\CircleMaster;
use Illuminate\Support\Facades\Storage;




use Session;


class DailyTTReportController extends Controller
{
    /**
     * Divisor for “Can be escalated till level” (Z): P = SD Creation–SD Closure minutes; Z = floor(P / divisor).
     * X = distinct person_level with call_duration > 0 and call within 20 min of SD creation.
     * Y = required levels (5 or 11). % SLA met = 100 * X / MIN(Z,Y) when MIN(Z,Y) >= 1, else 0.
     * The “1.5” sheet column header is legacy name; cell value is SLA text (Within SLA / Out of SLA), same as MIN(Z,Y) vs X rule.
     */
    private const DAILY_TT_ESCALATION_DIVISOR_MINUTES = 1.5;

    public function dailyTTAlarmReport()
    {

        $reportDate = \Carbon\Carbon::yesterday()->toDateString();

        try {

            $this->generateSlaCsvForDate();
            /* ===========================
            * COMMON DATE
            * =========================== */

            // $validRca = [
            //     'RCA: AC_FAIL',
            //     'RCA: DG_FAIL_TO_START',
            //     'RCA: FIRE_AND_SMOKE',
            //     'RCA: HIGH_ROOM_TEMPERATURE',
            //     'RCA: LOW_BATTERY',
            //     'RCA: RECTIFIER_FAIL',
            // ];



            $alarmGroups = [

                'RCA :AcFail' => [
                    'RCA: AC_FAIL',
                    'RCA :AcFail'
                ],

                'RCA :DgFailToStart' => [
                    'RCA: DG_FAIL_TO_START',
                    'RCA :DgFailToStart'
                ],

                'RCA :FireSmoke' => [
                    'RCA: FIRE_AND_SMOKE',
                    'RCA :FireSmoke'
                ],

                'RCA :HighRoomTemperature' => [
                    'RCA: HIGH_ROOM_TEMPERATURE',
                    'RCA :HighRoomTemperature'
                ],

                'RCA :LowBattery' => [
                    'RCA: LOW_BATTERY',
                    'RCA :LowBattery'
                ],

                'RCA :RectifierFail' => [
                    'RCA: RECTIFIER_FAIL',
                    'RCA :RectifierFail'
                ],
            ];

            $getMergedAlarmName = function ($alarmName) use ($alarmGroups) {

                foreach ($alarmGroups as $mainName => $names) {

                    if (in_array(trim($alarmName), array_map('trim', $names))) {
                        return $mainName;
                    }
                }

                return $alarmName;
            };

            $validRca = array_keys($alarmGroups);

            $allAlarmNames = collect($alarmGroups)
                ->flatten()
                ->unique()
                ->values()
                ->toArray();


            /* =====================================================
        //         * 1️⃣ DAILY TT ALARM SUMMARY (SITE TYPE)
        //         * ===================================================== */


            $rows = DB::table('mtx_tbl_nds_alarm as a')
                ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'a.MTX_NSSID')
                ->where('em.SITE_TYPE', '!=', 'MTX')
                ->where('em.SITE_TYPE', '!=', 'NORMAL')

                ->whereDate('a.CREATED_AT', $reportDate)
                ->whereNotNull('a.MTX_HPSM_TT')
                ->whereIn('a.rca_name', $validRca)
                ->where(function ($q) {
                    $q->where('a.IS_BUNCH_TT', 'NO')
                        ->orWhereNull('a.IS_BUNCH_TT');
                })
                //             ->whereRaw("
                //     NOT (
                //         UPPER(em.site_type) = 'HUB'
                //         AND a.rca_name IN ('RCA: AC_FAIL', 'RCA: DG_FAIL_TO_START', 'RCA: RECTIFIER_FAIL')
                //     )
                // ")
                ->select(
                    'a.rca_name',

                    DB::raw("
            COUNT(
                DISTINCT CASE 
                    WHEN UPPER(em.site_type) IN ('STRATEGIC','VTH') 
                    THEN a.MTX_HPSM_TT
                END
            ) AS STRATEGIC
        "),

                    DB::raw("
            COUNT(
                DISTINCT CASE 
                    WHEN UPPER(em.site_type) = 'NORMAL'
                    THEN a.MTX_HPSM_TT
                END
            ) AS NORMAL
        ")
                )
                ->groupBy('a.rca_name')
                ->get();



            $mail_content_1 = '
                    <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;">
                    Daily All Report Summary - ' . $reportDate . '
                    </h3>
                    <table border="1" cellpadding="6" cellspacing="0" width="100%">
                        <tr style="background:#17A2B8;color:#fff;">
                        <th>Alarm Name</th>
                        <th>Grand Total</th>
                        <th>STRATEGIC + VTH</th>
                        <th>NORMAL</th>
                        
                       
                        </tr>';
            //$grandTotal = ['HUB' => 0,  'STRATEGIC' => 0,  'NORMAL' => 0, 'GRAND_TOTAL' => 0];
            $grandTotal = ['STRATEGIC' => 0,  'NORMAL' => 0, 'GRAND_TOTAL' => 0];
            foreach ($rows as $row) {
                $rowTotal = $row->STRATEGIC + $row->NORMAL;

                $mail_content_1 .= '<tr>
                    <td>' . $getMergedAlarmName($row->rca_name) . '</td>
                    <td>' . $rowTotal . '</td>
                    <td>' . $row->STRATEGIC . '</td>
                    
                    <td>' . $row->NORMAL . '</td>
                    
                </tr>';


                $grandTotal['STRATEGIC'] += $row->STRATEGIC;

                $grandTotal['NORMAL'] += $row->NORMAL;
                $grandTotal['GRAND_TOTAL'] += $rowTotal;
            }
            $mail_content_1 .= "<tr style='font-weight:bold;background:#17A2B8;color:#fff;'>
                    <td>Grand Total</td>
                    
                    <td>{$grandTotal['GRAND_TOTAL']}</td>
                    <td>{$grandTotal['STRATEGIC']}</td>   
                    <td>{$grandTotal['NORMAL']}</td>
                    
                </tr>";
            $mail_content_1 .= '</table>';


            /* =====================================================
            * 1️⃣-A STRATEGIC SITE TYPE BREAKDOWN
            * ===================================================== */

            // Fetch STRATEGIC data with call counts and duration
            // Step 1: Get distinct TTs with call status (no duplicates from call_history)
            $strategicTTs = DB::table('mtx_tbl_nds_alarm as a')
                ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'a.MTX_NSSID')
                ->leftJoin('call_history as ch', 'ch.SDTT_ID', '=', 'a.MTX_UT_ID')

                ->whereIn(DB::raw('UPPER(em.SITE_TYPE)'), ['STRATEGIC', 'VTH'])
                ->where('em.SITE_TYPE', '!=', 'MTX')
                ->where('em.SITE_TYPE', '!=', 'NORMAL')

                ->whereDate('a.CREATED_AT', $reportDate)
                ->whereNotNull('a.MTX_HPSM_TT')
                ->whereIn('a.rca_name', $validRca)

                ->where(function ($q) {
                    $q->where('a.IS_BUNCH_TT', 'NO')
                        ->orWhereNull('a.IS_BUNCH_TT');
                })

                ->select(
                    'a.MTX_HPSM_TT',
                    'a.rca_name',

                    DB::raw('MIN(a.CREATED_AT) as CREATED_AT'),
                    DB::raw('MIN(a.ClosedTime) as ClosedTime'),

                    DB::raw("
            MAX(
                CASE
                    WHEN UPPER(ch.event) = 'CONNECTED'
                    THEN 1
                    ELSE 0
                END
            ) as has_call
        ")
                )

                ->groupBy(
                    'a.MTX_HPSM_TT',
                    'a.rca_name'
                )

                ->get();

            // Step 2: Process in PHP to correctly bucket by duration
            $strategicAgg = [];
            foreach ($strategicTTs as $tt) {
                //$rca = $tt->rca_name;
                $rca = $getMergedAlarmName($tt->rca_name);
                $has_call = $tt->has_call;
                $duration = Carbon::parse($tt->CREATED_AT)->diffInMinutes(Carbon::parse($tt->ClosedTime));

                if (!isset($strategicAgg[$rca])) {
                    $strategicAgg[$rca] = [
                        'rca_name' => $rca,
                        'total_tts' => 0,
                        'calls_initiated' => 0,
                        'calls_not_initiated' => 0,
                        'lt5' => 0,
                        'between5_10' => 0,
                        'gt10' => 0
                    ];
                }

                $strategicAgg[$rca]['total_tts']++;

                if ($has_call) {
                    $strategicAgg[$rca]['calls_initiated']++;
                } else {
                    $strategicAgg[$rca]['calls_not_initiated']++;
                    // Bucket only no-call TTs by duration
                    if ($duration <= 5) {
                        $strategicAgg[$rca]['lt5']++;
                    } elseif ($duration <= 10) {
                        $strategicAgg[$rca]['between5_10']++;
                    } else {
                        $strategicAgg[$rca]['gt10']++;
                    }
                }
            }

            $strategicData = collect($strategicAgg)->values();

            // Debug: list strategic TT ids where has_call=1 and actual CONNECTED calls
            // try {
            //     $strategicHasCallTTs = $strategicTTs->filter(function ($t) {
            //         return (int) $t->has_call === 1;
            //     })->pluck('MTX_HPSM_TT')->unique()->values()->all();

            //     $connectedTTs = DB::table('call_history as ch')
            //         ->join('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
            //         ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'mtx.MTX_NSSID')
            //         ->whereDate('mtx.CREATED_AT', $reportDate)
            //         ->whereRaw("TRIM(UPPER(em.site_type)) = 'STRATEGIC'")
            //         ->whereIn('mtx.rca_name', $validRca)
            //         ->where(function ($q) {
            //             $q->where('mtx.IS_BUNCH_TT', 'NO')->orWhereNull('mtx.IS_BUNCH_TT');
            //         })
            //         ->whereRaw("UPPER(ch.event) = 'CONNECTED'")
            //         ->pluck('mtx.MTX_HPSM_TT')
            //         ->unique()->values()->all();

            //     $onlyInHasCall = array_values(array_diff($strategicHasCallTTs, $connectedTTs));
            //     $onlyInConnected = array_values(array_diff($connectedTTs, $strategicHasCallTTs));

            //     $debugHtml = '<div style="background:#fff8e1;border:1px solid #ffd54f;padding:8px;margin-top:8px;">'
            //         . '<strong>DEBUG (Strategic TT sets)</strong><br>'
            //         . 'has_call_count=' . count($strategicHasCallTTs) . ', connected_count=' . count($connectedTTs)
            //         . ', only_in_has_call=' . count($onlyInHasCall) . ', only_in_connected=' . count($onlyInConnected)
            //         . '<br><small>OnlyInHasCall: ' . implode(', ', array_slice($onlyInHasCall, 0, 50)) . '</small>'
            //         . '<br><small>OnlyInConnected: ' . implode(', ', array_slice($onlyInConnected, 0, 50)) . '</small>'
            //         . '</div>';
            // } catch (\Throwable $e) {
            //     $debugHtml = '<div style="color:#900">DEBUG ERROR: ' . $e->getMessage() . '</div>';
            // }


            $mail_content_1_a = '
                <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;margin-top:15px;">
                    Daily TT Alarm Summary - STRATEGIC
                </h3>
                <table border="1" cellpadding="6" cellspacing="0" width="100%">
                    <tr style="background:#17A2B8;color:#fff;">
                        <th>Alarm Name</th>
                        <th>STRATEGIC</th>
                        <th>No. of TT for which is Call Initiated</th>
                        <th>No. of TT for which No calling done</th>
                        <th>&lt;=5</th>
                        <th>&lt;=10</th>
                        <th>&gt;10</th>
                    </tr>';

            $strategicGrandTotal = ['total' => 0, 'calls_init' => 0, 'calls_not_init' => 0, 'lt5' => 0, 'between5_10' => 0, 'gt10' => 0];
            foreach ($strategicData as $row) {
                $mail_content_1_a .= '<tr>
                    <td>' . $row['rca_name'] . '</td>
                    <td>' . $row['total_tts'] . '</td>
                    <td>' . $row['calls_initiated'] . '</td>
                    <td>' . $row['calls_not_initiated'] . '</td>
                    <td>' . $row['lt5'] . '</td>
                    <td>' . $row['between5_10'] . '</td>
                    <td>' . $row['gt10'] . '</td>
                </tr>';

                $strategicGrandTotal['total'] += $row['total_tts'];
                $strategicGrandTotal['calls_init'] += $row['calls_initiated'];
                $strategicGrandTotal['calls_not_init'] += $row['calls_not_initiated'];
                $strategicGrandTotal['lt5'] += $row['lt5'];
                $strategicGrandTotal['between5_10'] += $row['between5_10'];
                $strategicGrandTotal['gt10'] += $row['gt10'];
            }

            $mail_content_1_a .= "<tr style='font-weight:bold;background:#17A2B8;color:#fff;'>
                    <td>Grand Total</td>
                    <td>{$strategicGrandTotal['total']}</td>
                    <td>{$strategicGrandTotal['calls_init']}</td>
                    <td>{$strategicGrandTotal['calls_not_init']}</td>
                    <td>{$strategicGrandTotal['lt5']}</td>
                    <td>{$strategicGrandTotal['between5_10']}</td>
                    <td>{$strategicGrandTotal['gt10']}</td>
                </tr>";
            $mail_content_1_a .= '</table>';
            // append debug info if available
            if (isset($debugHtml)) {
                $mail_content_1_a .= $debugHtml;
            }


            /* =====================================================
            * 1️⃣-B HUB SITE TYPE BREAKDOWN
            * ===================================================== */

            // Fetch HUB data with call counts and duration
            //             $hubTTs = DB::table('mtx_tbl_nds_alarm as a')
            //                 ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'a.MTX_NSSID')
            //                 ->leftJoin('call_history as ch', 'ch.HPSM_TT', '=', 'a.MTX_HPSM_TT')
            //                 ->where('em.SITE_TYPE', 'HUB')
            //                 ->where('em.SITE_TYPE', '!=', 'MTX')
            //                 ->where('em.SITE_TYPE', '!=', 'NORMAL')
            //                 ->whereDate('a.CREATED_AT', $reportDate)
            //                 ->whereNotNull('a.MTX_HPSM_TT')
            //                 //->whereIn('a.rca_name', $validRca)
            //                 ->whereIn('rca_name', $validRca)
            //                 ->where(function ($q) {
            //                     $q->where('a.IS_BUNCH_TT', 'NO')
            //                         ->orWhereNull('a.IS_BUNCH_TT');
            //                 })
            //                 // Exclude 3 RCA for HUB
            //                 ->whereRaw("a.rca_name NOT IN ('RCA: AC_FAIL', 'RCA: DG_FAIL_TO_START', 'RCA: RECTIFIER_FAIL')")
            //                 ->select(
            //                     'a.MTX_HPSM_TT',
            //                     'a.rca_name',
            //                     'a.CREATED_AT',
            //                     'a.ClosedTime',
            //                     //DB::raw('MAX(CASE WHEN ch.HPSM_TT IS NOT NULL THEN 1 ELSE 0 END) as has_call')
            //                     DB::raw("MAX(CASE WHEN UPPER(ch.event) = 'CONNECTED' THEN 1 ELSE 0 END) as has_call")
            //                 )
            //                 ->groupBy('a.MTX_HPSM_TT', 'a.rca_name', 'a.CREATED_AT', 'a.ClosedTime')
            //                 ->get();


            //             // Step 2: Aggregate
            //             $hubAgg = [];

            //             foreach ($hubTTs as $tt) {

            //                 //rca = $tt->rca_name;
            //                 $rca = $getMergedAlarmName($tt->rca_name);
            //                 $has_call = $tt->has_call;
            //                 $duration = Carbon::parse($tt->CREATED_AT)->diffInMinutes(Carbon::parse($tt->ClosedTime));

            //                 if (!isset($hubAgg[$rca])) {
            //                     $hubAgg[$rca] = [
            //                         'rca_name' => $rca,
            //                         'total_tts' => 0,
            //                         'calls_initiated' => 0,
            //                         'calls_not_initiated' => 0,
            //                         'lt5' => 0,
            //                         'between5_10' => 0,
            //                         'gt10' => 0
            //                     ];
            //                 }

            //                 $hubAgg[$rca]['total_tts']++;

            //                 if ($has_call) {
            //                     $hubAgg[$rca]['calls_initiated']++;
            //                 } else {
            //                     $hubAgg[$rca]['calls_not_initiated']++;

            //                     // Bucket only TT with NO CALL
            //                     if ($duration <= 5) {
            //                         $hubAgg[$rca]['lt5']++;
            //                     } elseif ($duration <= 10) {
            //                         $hubAgg[$rca]['between5_10']++;
            //                     } else {
            //                         $hubAgg[$rca]['gt10']++;
            //                     }
            //                 }
            //             }

            //             $hubData = collect($hubAgg)->values();


            //             // HTML Table Creation
            //             $mail_content_1_b = '
            //     <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;margin-top:15px;">
            //         Daily TT Alarm Summary - HUB
            //     </h3>
            //     <table border="1" cellpadding="6" cellspacing="0" width="100%">
            //         <tr style="background:#17A2B8;color:#fff;">
            //             <th>Alarm Name</th>
            //             <th>HUB</th>
            //             <th>No. of TT for which is Call Initiated</th>
            //             <th>No. of TT for which No calling done</th>
            //             <th>&lt;=5</th>
            //             <th>&lt;=10</th>
            //             <th>&gt;10</th>
            //         </tr>';

            //             $hubGrandTotal = [
            //                 'total' => 0,
            //                 'calls_init' => 0,
            //                 'calls_not_init' => 0,
            //                 'lt5' => 0,
            //                 'between5_10' => 0,
            //                 'gt10' => 0
            //             ];

            //             foreach ($hubData as $row) {

            //                 $mail_content_1_b .= '
            //         <tr>
            //             <td>' . $row['rca_name'] . '</td>
            //             <td>' . $row['total_tts'] . '</td>
            //             <td>' . $row['calls_initiated'] . '</td>
            //             <td>' . $row['calls_not_initiated'] . '</td>
            //             <td>' . $row['lt5'] . '</td>
            //             <td>' . $row['between5_10'] . '</td>
            //             <td>' . $row['gt10'] . '</td>
            //         </tr>';

            //                 $hubGrandTotal['total'] += $row['total_tts'];
            //                 $hubGrandTotal['calls_init'] += $row['calls_initiated'];
            //                 $hubGrandTotal['calls_not_init'] += $row['calls_not_initiated'];
            //                 $hubGrandTotal['lt5'] += $row['lt5'];
            //                 $hubGrandTotal['between5_10'] += $row['between5_10'];
            //                 $hubGrandTotal['gt10'] += $row['gt10'];
            //             }

            //             $mail_content_1_b .= '
            //     <tr style="font-weight:bold;background:#17A2B8;color:#fff;">
            //         <td>Grand Total</td>
            //         <td>' . $hubGrandTotal['total'] . '</td>
            //         <td>' . $hubGrandTotal['calls_init'] . '</td>
            //         <td>' . $hubGrandTotal['calls_not_init'] . '</td>
            //         <td>' . $hubGrandTotal['lt5'] . '</td>
            //         <td>' . $hubGrandTotal['between5_10'] . '</td>
            //         <td>' . $hubGrandTotal['gt10'] . '</td>
            //     </tr>
            // </table>';



            //         * 3️⃣ TOTAL CALLS INITIATED FOR TT CREATED
            //         * ===================================================== */

            $personLevels = ['L1', 'L2', 'L3', 'L4', 'L5', 'L6', 'L7', 'L8', 'L9', 'L10', 'L11', 'L12'];

            $callData = DB::table('call_history as ch')
                ->join('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
                ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'mtx.MTX_NSSID')

                ->whereDate('mtx.CREATED_AT', $reportDate)
                ->where('em.SITE_TYPE', '!=', 'MTX')
                ->whereNotNull('mtx.MTX_HPSM_TT')
                ->whereIn('mtx.rca_name', $validRca)

                ->whereRaw("UPPER(ch.event) = 'CONNECTED'")

                ->where(function ($q) {
                    //             $q->whereRaw("
                    //     NOT (
                    //         UPPER(em.site_type) = 'HUB'
                    //         AND mtx.rca_name IN (
                    //             'RCA: AC_FAIL',
                    //             'RCA: DG_FAIL_TO_START',
                    //             'RCA: RECTIFIER_FAIL'
                    //         )
                    //     )
                    // ");
                })

                ->where(function ($q) {
                    $q->where('mtx.IS_BUNCH_TT', 'NO')
                        ->orWhereNull('mtx.IS_BUNCH_TT');
                })

                ->select(
                    'mtx.rca_name',
                    'ch.person_level',
                    DB::raw("UPPER(em.site_type) as site_type"),

                    // only unique TT count
                    DB::raw("COUNT(DISTINCT mtx.MTX_HPSM_TT) as cnt")
                )

                ->groupBy(
                    'mtx.rca_name',
                    'ch.person_level',
                    DB::raw("UPPER(em.site_type)")
                )

                ->get();


            // Initialize report structure
            $callReport = [];
            foreach ($validRca as $alarm) {
                foreach ($personLevels as $lvl) {
                    // $callReport[$alarm][$lvl]['HUB'] = 0;
                    $callReport[$alarm][$lvl]['STRATEGIC'] = 0;
                }
            }

            // Fill call counts
            foreach ($callData as $row) {
                $lvl = strtoupper($row->person_level);
                $site = $row->site_type ?? 'STRATEGIC'; // default STRATEGIC if null
                //$callReport[$row->rca_name][$lvl][$site] = $row->cnt;   
                $callReport[$getMergedAlarmName($row->rca_name)][$lvl][$site] = $row->cnt;
            }

            // Initialize grand totals
            $grandCallTotal = [];
            foreach ($personLevels as $lvl) {
                //$grandCallTotal[$lvl]['HUB'] = 0;
                $grandCallTotal[$lvl]['STRATEGIC'] = 0;
                $grandCallTotal[$lvl]['TOTAL'] = 0;
            }
            $grandCallTotal['TOTAL_ALL'] = 0;

            // Build table
            $mail_content_3 = '
                <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;margin-top:25px;">
                    Total Calls Initiated for TT Created
                </h3>
                <table border="1" cellpadding="5" cellspacing="0" width="100%" style="font-size:11px;text-align:center;">
                <tr style="background:#17A2B8;color:#fff;">
                    <th rowspan="2">Alarm</th>
                    <th colspan="2">Total</th>';


            foreach ($personLevels as $lvl) {
                $mail_content_3 .= "<th colspan='2'>{$lvl}</th>";
            }
            $mail_content_3 .= "</tr>";

            $mail_content_3 .= '<tr style="background:#17A2B8;color:#fff;">';
            $mail_content_3 .= "<th>S</th><th>T</th>";
            foreach ($personLevels as $lvl) {
                $mail_content_3 .= "<th>S</th><th>T</th>";
            }
            $mail_content_3 .= "</tr>";

            // Rows
            foreach ($validRca as $alarm) {

                $rowTotalStr = 0;

                // total calculate
                foreach ($personLevels as $lvl) {
                    $rowTotalStr += $callReport[$alarm][$lvl]['STRATEGIC'];
                }

                $rowTotalAll = $rowTotalStr;

                // row start + total first
                $mail_content_3 .= "<tr>
                    <td>{$alarm}</td>
                    <td>{$rowTotalStr}</td>
                    <td>{$rowTotalAll}</td>";

                foreach ($personLevels as $lvl) {

                    $str = $callReport[$alarm][$lvl]['STRATEGIC'];
                    $total = $str;

                    $grandCallTotal[$lvl]['STRATEGIC'] += $str;
                    $grandCallTotal[$lvl]['TOTAL'] += $total;

                    $mail_content_3 .= "<td>{$str}</td><td>{$total}</td>";
                }

                $grandCallTotal['TOTAL_ALL'] += $rowTotalAll;

                $mail_content_3 .= "</tr>";
            }

            // Grand total row
            $gStr = 0;
            $gTotal = 0;

            foreach ($personLevels as $lvl) {
                $gStr += $grandCallTotal[$lvl]['STRATEGIC'];
                $gTotal += $grandCallTotal[$lvl]['TOTAL'];
            }

            $mail_content_3 .= '<tr style="font-weight:bold;background:#17A2B8;color:#fff;">
    <td>Grand Total</td>
    <td>' . $gStr . '</td>
    <td>' . $gTotal . '</td>';

            foreach ($personLevels as $lvl) {

                $str = $grandCallTotal[$lvl]['STRATEGIC'];
                $total = $grandCallTotal[$lvl]['TOTAL'];

                $mail_content_3 .= "<td>{$str}</td><td>{$total}</td>";
            }

            $mail_content_3 .= "</tr>";
            $mail_content_3 .= '</table>';



            /* =====================================================
                    * TT CLOSED WITH DURATION RANGE (H/S/T)
                    * ===================================================== */
            $alarmIds = ChildAlarms::pluck('ALARM_ID');
            $closed = DB::table('mtx_tbl_nds_alarm as a')
                ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'a.MTX_NSSID')

                ->where('em.SITE_TYPE', '!=', 'MTX')
                ->where('em.SITE_TYPE', '!=', 'NORMAL')

                ->whereDate('a.CREATED_AT', $reportDate)

                ->whereNotNull('a.MTX_HPSM_TT')

                ->whereIn('a.rca_name', $validRca)

                ->where(function ($q) {
                    $q->where('a.IS_BUNCH_TT', 'NO')
                        ->orWhereNull('a.IS_BUNCH_TT');
                })

                //             ->whereRaw("
                //     NOT (
                //         UPPER(em.site_type) = 'HUB'
                //         AND a.rca_name IN (
                //             'RCA: AC_FAIL',
                //             'RCA: DG_FAIL_TO_START',
                //             'RCA: RECTIFIER_FAIL'
                //         )
                //     )
                // ")

                ->select(
                    'a.MTX_HPSM_TT',
                    'a.rca_name',

                    DB::raw("UPPER(em.site_type) as site_type"),

                    DB::raw("
    COALESCE(
        TIMESTAMPDIFF(
            MINUTE,
            MIN(a.CREATED_AT),
            MIN(a.ClosedTime)
        ), 0
    ) as d
")
                )

                ->groupBy(
                    'a.MTX_HPSM_TT',
                    'a.rca_name',
                    DB::raw("UPPER(em.site_type)")
                )

                ->get();



            /* ===============================
            * INIT ARRAY
            * =============================== */
            $duration = [];
            foreach ($validRca as $a) {
                $duration[$a] = [
                    'lt5_STRATEGIC' => 0,
                    'lt5_TOTAL' => 0,

                    '5_10_STRATEGIC' => 0,
                    '5_10_TOTAL' => 0,

                    '10_20_STRATEGIC' => 0,
                    '10_20_TOTAL' => 0,

                    'gt20_STRATEGIC' => 0,
                    'gt20_TOTAL' => 0,

                    'total_STRATEGIC' => 0,
                    'total_TOTAL' => 0
                ];
            }

            /* ===============================
            * FILL DATA
            * =============================== */
            foreach ($closed as $c) {

                //$site = ($c->site_type === 'HUB') ? 'HUB' : 'STRATEGIC';
                $site = 'STRATEGIC';

                if ($c->d < 5) {
                    $duration[$c->rca_name]["lt5_{$site}"]++;
                    $duration[$c->rca_name]['lt5_TOTAL']++;
                } elseif ($c->d < 10) {
                    $duration[$c->rca_name]["5_10_{$site}"]++;
                    $duration[$c->rca_name]['5_10_TOTAL']++;
                } elseif ($c->d < 20) {
                    $duration[$c->rca_name]["10_20_{$site}"]++;
                    $duration[$c->rca_name]['10_20_TOTAL']++;
                } else {
                    $duration[$c->rca_name]["gt20_{$site}"]++;
                    $duration[$c->rca_name]['gt20_TOTAL']++;
                }

                $duration[$c->rca_name]["total_{$site}"]++;
                $duration[$c->rca_name]['total_TOTAL']++;
            }

            /* ===============================
            * GRAND TOTAL INIT
            * =============================== */
            $grandDuration = [];
            foreach (['lt5', '5_10', '10_20', 'gt20', 'total'] as $r) {
                $grandDuration["{$r}_STRATEGIC"] = 0;
                $grandDuration["{$r}_TOTAL"] = 0;
            }

            /* ===============================
            * BUILD TABLE
            * =============================== */

            $mail_content_4 = '
            <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;margin-top:25px;">
                TT Closed with Duration Range
            </h3>
            <table border="1" cellpadding="5" cellspacing="0" width="100%" style="font-size:11px;text-align:center;">
            <tr style="background:#17A2B8;color:#fff;">
                <th rowspan="2">Alarm</th>
                <th colspan="2">Total</th>
                <th colspan="2"><5</th>
                <th colspan="2">5 &ndash; 10</th>
                <th colspan="2">10 &ndash; 20</th>
                <th colspan="2">>20</th>
                
            </tr>
            
            <tr style="background:#17A2B8;color:#fff;">
                <th>S</th><th>T</th>
                <th>S</th><th>T</th>
                <th>S</th><th>T</th>
                <th>S</th><th>T</th>
                <th>S</th><th>T</th>
            </tr>';

            /* ===============================
            * ROWS
            * =============================== */
            foreach ($validRca as $a) {
                $d = $duration[$a];

                foreach ($grandDuration as $k => $v) {
                    $grandDuration[$k] += $d[$k];
                }

                $mail_content_4 .= "<tr>
                <td>$a</td>

                <td>{$d['total_STRATEGIC']}</td>
                <td>{$d['total_TOTAL']}</td>

                <td>{$d['lt5_STRATEGIC']}</td>
                <td>{$d['lt5_TOTAL']}</td>

                <td>{$d['5_10_STRATEGIC']}</td>
                <td>{$d['5_10_TOTAL']}</td>

                <td>{$d['10_20_STRATEGIC']}</td>
                <td>{$d['10_20_TOTAL']}</td>

                <td>{$d['gt20_STRATEGIC']}</td>
                <td>{$d['gt20_TOTAL']}</td>
                </tr>";
            }

            /* ===============================
            * GRAND TOTAL ROW
            * =============================== */
            $mail_content_4 .= "<tr style='font-weight:bold;background:#17A2B8;color:#fff;'>
    <td>Grand Total</td>

   <td>{$grandDuration['total_STRATEGIC']}</td>
   <td>{$grandDuration['total_TOTAL']}</td>

<td>{$grandDuration['lt5_STRATEGIC']}</td>
<td>{$grandDuration['lt5_TOTAL']}</td>

<td>{$grandDuration['5_10_STRATEGIC']}</td>
<td>{$grandDuration['5_10_TOTAL']}</td>

<td>{$grandDuration['10_20_STRATEGIC']}</td>
<td>{$grandDuration['10_20_TOTAL']}</td>

<td>{$grandDuration['gt20_STRATEGIC']}</td>
<td>{$grandDuration['gt20_TOTAL']}</td>
</tr>";

            $mail_content_4 .= '</table>';


            /* =====================================================
            //* 5️⃣ NUMBER OF CALLS INITIATED FOR TT CLOSED (CALL BASED)
            //* ===================================================== */

            /* =====================================================
            * Number of Calls Initiated for TT Closed with Duration Range (H | S | T)
            * ===================================================== */
            $openTT = DB::table('mtx_tbl_nds_alarm as a')
                ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'a.MTX_NSSID')

                ->whereNotNull('a.MTX_HPSM_TT')

                ->where('em.SITE_TYPE', '!=', 'MTX')
                ->where('em.SITE_TYPE', '!=', 'NORMAL')

                ->whereDate('a.CREATED_AT', $reportDate)

                ->whereIn('a.rca_name', $validRca)

                ->where(function ($q) {
                    $q->where('a.IS_BUNCH_TT', 'NO')
                        ->orWhereNull('a.IS_BUNCH_TT');
                })

                ->select(
                    'a.rca_name',

                    // HUB unique TT count
                    //             DB::raw("
                    //     COUNT(
                    //         DISTINCT CASE
                    //             WHEN TRIM(UPPER(em.site_type)) = 'HUB'
                    //             AND a.rca_name NOT IN (
                    //                 'RCA: AC_FAIL',
                    //                 'RCA: DG_FAIL_TO_START',
                    //                 'RCA: RECTIFIER_FAIL'
                    //             )
                    //             THEN a.MTX_HPSM_TT
                    //         END
                    //     ) AS S
                    // "),

                    // STRATEGIC/VTH unique TT count
                    //             DB::raw("
                    //     COUNT(
                    //         DISTINCT CASE
                    //             WHEN TRIM(UPPER(em.site_type)) != 'HUB'
                    //             THEN a.MTX_HPSM_TT
                    //         END
                    //     ) AS S
                    // "),

                    // TOTAL unique TT count
                    DB::raw("
                        COUNT(DISTINCT a.MTX_HPSM_TT) as S
                    "),
                    DB::raw("
                        COUNT(DISTINCT a.MTX_HPSM_TT) as T
                    ")
                )

                ->groupBy('a.rca_name')

                ->get()

                ->keyBy('rca_name')

                ->toArray();
            

            // 🔹 INIT ARRAY
            $callDuration = [];
            foreach ($validRca as $a) {
                $callDuration[$a] = [

                    'lt5_S' => 0,
                    'lt5_T' => 0,

                    '5_10_S' => 0,
                    '5_10_T' => 0,

                    '10_20_S' => 0,
                    '10_20_T' => 0,

                    'gt20_S' => 0,
                    'gt20_T' => 0,

                    'total_S' => 0,
                    'total_T' => 0,
                ];
            }

            // 🔹 GRAND TOTAL INIT
            $grand = [];
            foreach (
                [
                    'lt5',
                    '5_10',
                    '10_20',
                    'gt20',
                    'total'
                ] as $r
            ) {

                $grand["{$r}_S"] = 0;
                $grand["{$r}_T"] = 0;
            }

            //$grandOpen = ['S' => 0, 'T' => 0];
            $grandOpen = ['S' => 0, 'T' => 0];



            // 🔹 FETCH CLOSED TTs WITH SITE TYPE
            $callsClosed = DB::table(DB::raw("
                (SELECT DISTINCT SDTT_ID 
                FROM call_history 
                WHERE UPPER(event) = 'CONNECTED'
              
                ) as ch
            "))
                ->join('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
                ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'mtx.MTX_NSSID')
                ->where('em.SITE_TYPE', '!=', 'MTX')
                ->where('em.SITE_TYPE', '!=', 'NORMAL')

                ->whereNotNull('mtx.MTX_HPSM_TT')
                ->whereDate('mtx.CREATED_AT', $reportDate)
                ->whereIn('mtx.rca_name', $validRca)
                ->where(function ($q) {
                    $q->where('mtx.IS_BUNCH_TT', 'NO')
                        ->orWhereNull('mtx.IS_BUNCH_TT');
                })
                ->select(
                    'mtx.MTX_UT_ID',
                    'mtx.rca_name',
                    DB::raw('TIMESTAMPDIFF(MINUTE, mtx.CREATED_AT, mtx.ClosedTime) as d'),
                    DB::raw("'S' AS site")
                    //             DB::raw("
                    //     CASE 
                    //         WHEN UPPER(em.site_type) = 'HUB'
                    //             AND mtx.rca_name NOT IN (
                    //                 'RCA: AC_FAIL',
                    //                 'RCA: DG_FAIL_TO_START',
                    //                 'RCA: RECTIFIER_FAIL'
                    //             )
                    //         THEN 'H' 
                    //         ELSE 'S' 
                    //     END AS site
                    // ")
                )

                ->get();

            // 🔹 BUCKET LOGIC
            foreach ($callsClosed as $c) {

                // skip if duration is NULL or negative
                if ($c->d === null || $c->d < 0) continue;

                $s = $c->site;

                if ($c->d < 5) {
                    $b = 'lt5';
                } elseif ($c->d < 10) {
                    $b = '5_10';
                } elseif ($c->d < 20) {
                    $b = '10_20';
                } else {
                    $b = 'gt20';
                }

                $callDuration[$c->rca_name]["{$b}_{$s}"] = ($callDuration[$c->rca_name]["{$b}_{$s}"] ?? 0) + 1;
                $callDuration[$c->rca_name]["{$b}_T"] = ($callDuration[$c->rca_name]["{$b}_T"] ?? 0) + 1;

                $callDuration[$c->rca_name]["total_{$s}"] = ($callDuration[$c->rca_name]["total_{$s}"] ?? 0) + 1;
                $callDuration[$c->rca_name]["total_T"] = ($callDuration[$c->rca_name]["total_T"] ?? 0) + 1;
            }

            // 🔹 BUILD HTML
            $mail_content_5 = '
                <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;margin-top:25px;">
                    Number of Calls Initiated for TT Closed with Duration Range
                </h3>

                <table border="1" cellpadding="5" cellspacing="0" width="100%" style="font-size:11px;">
                <tr style="background:#17A2B8;color:#fff;">
                    <th rowspan="2">Alarm</th>
                     <th colspan="2">Total</th>
                    <th colspan="2"><5</th>
                    <th colspan="2">5 - 10</th>
                    <th colspan="2">10 - 20</th>
                    <th colspan="2">>20</th>
                    <th colspan="2">Open TT</th>
                   
                </tr>
                <tr style="background:#17A2B8;color:#fff;">
                 <th>S</th><th>T</th>
                   <th>S</th><th>T</th>
                   <th>S</th><th>T</th>
                  <th>S</th><th>T</th>
                    <th>S</th><th>T</th>
                <th>S</th><th>T</th>
                </tr>';

            // 🔹 ROWS
            foreach ($validRca as $a) {

                $d = $callDuration[$a];
                $o = $openTT[$a] ?? (object)['H' => 0, 'S' => 0, 'T' => 0];

                foreach ($grand as $k => $v) $grand[$k] += $d[$k];
                //$grandOpen['H'] += $o->H;
                $grandOpen['S'] += $o->S;
                $grandOpen['T'] += $o->T;

                $mail_content_5 .= "
                    <tr>
                        <td>$a</td>
                        <td>{$d['total_S']}</td><td>{$d['total_T']}</td>
                        <td>{$d['lt5_S']}</td><td>{$d['lt5_T']}</td>
                        <td>{$d['5_10_S']}</td><td>{$d['5_10_T']}</td>
                        <td>{$d['10_20_S']}</td><td>{$d['10_20_T']}</td>
                        <td>{$d['gt20_S']}</td><td>{$d['gt20_T']}</td>
                        <td>{$o->S}</td><td>{$o->T}</td>
                       
                    </tr>";
            }


            // 🔹 GRAND TOTAL ROW
            $mail_content_5 .= "
                <tr style='font-weight:bold;background:#17A2B8;color:#fff;'>
                    <td>Grand Total</td>
                     <td>{$grand['total_S']}</td><td>{$grand['total_T']}</td>
                    <td>{$grand['lt5_S']}</td><td>{$grand['lt5_T']}</td>
                    <td>{$grand['5_10_S']}</td><td>{$grand['5_10_T']}</td>
                    <td>{$grand['10_20_S']}</td><td>{$grand['10_20_T']}</td>
                    <td>{$grand['gt20_S']}</td><td>{$grand['gt20_T']}</td>
                    <td>{$grandOpen['S']}</td><td>{$grandOpen['T']}</td>
                   
                </tr>
                </table>";



            /* =====================================================
                * 2️⃣ TT COUNT BY CALL LEVEL (L1–L11 YES/NO) WITH H/S/T
                * ===================================================== */

            $ttsRaw = DB::table('mtx_tbl_nds_alarm as a')

                ->leftJoin('call_history as c', 'c.SDTT_ID', '=', 'a.MTX_UT_ID')

                ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'a.MTX_NSSID')

                ->where('em.SITE_TYPE', '!=', 'MTX')
                ->where('em.SITE_TYPE', '!=', 'NORMAL')

                ->where(function ($q) {
                    $q->where('a.IS_BUNCH_TT', 'NO')
                        ->orWhereNull('a.IS_BUNCH_TT');
                })

                ->whereDate('a.CREATED_AT', $reportDate)

                ->whereIn('a.rca_name', $validRca)

                // ->whereRaw("
                //     NOT (
                //         UPPER(em.site_type) = 'HUB'
                //         AND a.rca_name IN (
                //             'RCA: AC_FAIL',
                //             'RCA: DG_FAIL_TO_START',
                //             'RCA: RECTIFIER_FAIL'
                //         )
                //     )
                // ")

                ->select(
                    'a.MTX_HPSM_TT',
                    'a.rca_name',

                    DB::raw('UPPER(em.site_type) as site_type'),

                    // highest escalation level
                    DB::raw('MAX(c.person_level) as person_level'),

                    DB::raw("
            MAX(
                CASE
                    WHEN UPPER(c.event) = 'CONNECTED'
                    THEN 1
                    ELSE 0
                END
            ) as has_call
        ")
                )

                ->groupBy(
                    'a.MTX_HPSM_TT',
                    'a.rca_name',
                    DB::raw('UPPER(em.site_type)')
                )

                ->get();


            $tts = [];
            foreach ($ttsRaw as $row) {
                $tt = $row->MTX_HPSM_TT;
                if (!isset($tts[$tt])) {
                    $tts[$tt] = ['rca_name' => $getMergedAlarmName($row->rca_name), 'levels' => [], 'site_types' => []];
                }
                if ($row->person_level && isset($row->has_call) && (int)$row->has_call === 1) {
                    $lvl = (int) ltrim(strtoupper($row->person_level), 'L');
                    if ($lvl >= 1 && $lvl <= 12) {
                        $tts[$tt]['levels'][] = $lvl;
                        // Track site type for this TT only when a CONNECTED call exists
                        $site = 'STRATEGIC';
                        $tts[$tt]['site_types'][$lvl][] = $site;
                    }
                }
            }

            // Initialize report data
            $reportData = [];
            foreach ($validRca as $alarm) {

                for ($i = 1; $i <= 12; $i++) {
                    //$reportData[$alarm]["L{$i}_HUB_YES"] = 0;
                    $reportData[$alarm]["L{$i}_STRATEGIC_YES"] = 0;
                    $reportData[$alarm]["L{$i}_TOTAL_YES"] = 0;

                    //$reportData[$alarm]["L{$i}_HUB_NO"] = 0;
                    $reportData[$alarm]["L{$i}_STRATEGIC_NO"] = 0;
                    $reportData[$alarm]["L{$i}_TOTAL_NO"] = 0;
                }
                $reportData[$alarm]['total'] = 0;
            }

            // Fill report data with YES/NO counts by site type
            foreach ($tts as $tt) {
                $alarm = $tt['rca_name'];
                $reportData[$alarm]['total']++;

                for ($i = 1; $i <= 12; $i++) {
                    $siteArray = isset($tt['site_types'][$i]) ? $tt['site_types'][$i] : [];

                    // YES counts
                    //$hubYes = in_array('HUB', $siteArray) ? 1 : 0;
                    $strategicYes = in_array('STRATEGIC', $siteArray) ? 1 : 0;
                    $totalYes = $strategicYes;

                    //$reportData[$alarm]["L{$i}_HUB_YES"] += $hubYes;
                    $reportData[$alarm]["L{$i}_STRATEGIC_YES"] += $strategicYes;
                    $reportData[$alarm]["L{$i}_TOTAL_YES"] += $totalYes;

                    // NO counts - if site type is NOT in siteArray, it's a NO
                    // $blockedRcaHub = [
                    //     'RCA: AC_FAIL',
                    //     'RCA: DG_FAIL_TO_START',
                    //     'RCA: RECTIFIER_FAIL'
                    // ];

                    // HUB NO - count if HUB was not called AND RCA is not blocked
                    // if ($hubYes == 0 && !in_array($alarm, $blockedRcaHub)) {
                    //     $reportData[$alarm]["L{$i}_HUB_NO"]++;
                    // }

                    // STRATEGIC NO - count if STRATEGIC was not called
                    if ($strategicYes == 0) {
                        $reportData[$alarm]["L{$i}_STRATEGIC_NO"]++;
                        $reportData[$alarm]["L{$i}_TOTAL_NO"]++;
                    }

                    // TOTAL_NO = HUB_NO + Strategic NO
                    //$hubNo = ($hubYes == 0 && !in_array($alarm, $blockedRcaHub)) ? 1 : 0;
                    // $strategicNo = ($strategicYes == 0) ? 1 : 0;
                    //$reportData[$alarm]["L{$i}_TOTAL_NO"] += ($hubNo + $strategicNo);
                }
            }

            // Calculate grand totals
            $grandTotals = [];
            for ($i = 1; $i <= 12; $i++) {
                //$grandTotals["L{$i}_HUB_YES"] = 0;
                $grandTotals["L{$i}_STRATEGIC_YES"] = 0;
                $grandTotals["L{$i}_TOTAL_YES"] = 0;

                //$grandTotals["L{$i}_HUB_NO"] = 0;
                $grandTotals["L{$i}_STRATEGIC_NO"] = 0;
                $grandTotals["L{$i}_TOTAL_NO"] = 0;
            }
            $grandTotals['total'] = 0;

            foreach ($validRca as $alarm) {
                for ($i = 1; $i <= 12; $i++) {

                    $grandTotals["L{$i}_STRATEGIC_YES"] += $reportData[$alarm]["L{$i}_STRATEGIC_YES"];
                    $grandTotals["L{$i}_TOTAL_YES"] += $reportData[$alarm]["L{$i}_TOTAL_YES"];

                    $grandTotals["L{$i}_STRATEGIC_NO"] += $reportData[$alarm]["L{$i}_STRATEGIC_NO"];
                    $grandTotals["L{$i}_TOTAL_NO"] += $reportData[$alarm]["L{$i}_TOTAL_NO"];
                }
                $grandTotals['total'] += $reportData[$alarm]['total'];
            }

            // Build table
            $mail_content_2 = '
            <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;margin-top:25px;">
                TT Count by Call Initiation Status (L1 &ndash; L12)
            </h3>
            <table border="1" cellpadding="5" cellspacing="0" width="100%" style="font-size:10px;">
            <tr style="background:#17A2B8;color:#fff;">
                <th rowspan="2">Alarm</th> <th rowspan="2">Total</th>';

            for ($i = 1; $i <= 12; $i++) {
                $mail_content_2 .= '<th colspan="4">L' . $i . '</th>';
            }
            $mail_content_2 .= '</tr><tr style="background:#17A2B8;color:#fff;">';

            for ($i = 1; $i <= 12; $i++) {

                $mail_content_2 .= '<th>S-NO</th><th>S-YES</th>';
                $mail_content_2 .= '<th>T-NO</th><th>T-YES</th>';
            }
            $mail_content_2 .= '</tr>';

            // Fill rows
            foreach ($validRca as $alarm) {
                $mail_content_2 .= '<tr>
                <td>' . $alarm . '</td>
                <td>' . $reportData[$alarm]['total'] . '</td>';
                for ($i = 1; $i <= 12; $i++) {

                    $mail_content_2 .= '<td>' . $reportData[$alarm]["L{$i}_STRATEGIC_NO"] . '</td>';
                    $mail_content_2 .= '<td>' . $reportData[$alarm]["L{$i}_STRATEGIC_YES"] . '</td>';
                    $mail_content_2 .= '<td>' . $reportData[$alarm]["L{$i}_TOTAL_NO"] . '</td>';
                    $mail_content_2 .= '<td>' . $reportData[$alarm]["L{$i}_TOTAL_YES"] . '</td>';
                }
                $mail_content_2 .= '</tr>';
            }

            // Grand total row
            $mail_content_2 .= '<tr style="font-weight:bold;background:#17A2B8;color:#fff;">
            <td>Grand Total</td>
            <td>' . $grandTotals['total'] . '</td>';
            for ($i = 1; $i <= 12; $i++) {
                $mail_content_2 .= '<td>' . $grandTotals["L{$i}_STRATEGIC_NO"] . '</td>';
                $mail_content_2 .= '<td>' . $grandTotals["L{$i}_STRATEGIC_YES"] . '</td>';
                $mail_content_2 .= '<td>' . $grandTotals["L{$i}_TOTAL_NO"] . '</td>';
                $mail_content_2 .= '<td>' . $grandTotals["L{$i}_TOTAL_YES"] . '</td>';
            }
            $mail_content_2 .= '</tr>';

            $mail_content_2 .= '</table>';



            /* =====================================================
            * FINAL MAIL
            * ===================================================== */

            $final_mail = "
            <html><body style='font-family:Arial'>
                $mail_content_1<br><br>
                $mail_content_1_a<br><br>
                
                $mail_content_3<br><br>
                $mail_content_4<br><br>
                $mail_content_5<br><br>
                $mail_content_2<br><br>  
                
                Regards,<br>CloudCatch MTX SmartDesk Team<br>
                <small>System generated mail</small>
            </body></html>";


            // CustomHelpers::sendMailWithFileAttachDailyAutoMail(
            //     "ankit.singh@cloudcatch.co",  // TO
            //     "ankit.singh@cloudcatch.co",   // CC
            //     "",
            //     $final_mail,
            //     $attachments
            // );

            $subject = "Daily BSS Report Summary";
            $to = "ankit.singh@cloudcatch.co,sneharajgure11@gmail.com,roshan.gawade@cloudcatch.co,pratyush.srivastava@vodafoneidea.com,srinivasan.ramakrishnan@vodafoneidea.com,manish.m1@vodafoneidea.com,dhirendra.pratap1@vodafoneidea.com,mahadev.shahane2@vodafoneidea.com,tejaswini.yadav@vodafoneidea.com,pranoti.bhore@cloudcatch.co";

            //$to = "ankit.singh@cloudcatch.co";
            //$to = "sneharajgure11@gmail.com,pranoti.bhore@cloudcatch.co,roshan.gawade@cloudcatch.co,ankit.singh@cloudcatch.co";
            //$cc = "sneharajgure11@gmail.com";
            $cc = "ankit.singh@cloudcatch.co,sneharajgure11@gmail.com";
            sleep(3);

            echo $final_mail;

            $csvDirectory = public_path('csvAttech');
            $csvFileName1 = 'daily_tt_csv_report.csv';

            $csvFilePath1 = $csvDirectory . DIRECTORY_SEPARATOR . $csvFileName1;


            // Wait for files to be fully written and closed
            sleep(2);

            // Copy CSV files to remote server using SCP
            $remoteServer = 'l2unix@10.19.71.156';
            $remotePath = '/home/l2unix/cloudcatchmail/files';
            $sshKey = '/var/www/html/id_rsa';
            $sshConfig = '/var/www/html/ssh_config';

            // Ensure files exist and have content before copying
            $logFile = "/var/www/html/sshdebug.log";
            $filesReady = false;
            $maxRetries = 5;
            $retryCount = 0;

            // Retry logic to ensure files are fully written
            while ($retryCount < $maxRetries && !$filesReady) {
                if (file_exists($csvFilePath1)) {
                    $file1Size = filesize($csvFilePath1);


                    // Check if files have content (at least header row)
                    if ($file1Size > 0) {
                        $filesReady = true;
                    } else {
                        $retryCount++;
                        sleep(1);
                    }
                } else {
                    $retryCount++;
                    sleep(1);
                }
            }

            if ($filesReady) {
                // Create a known_hosts file in a writable location
                $knownHostsFile = '/tmp/known_hosts_' . get_current_user();
                if (!file_exists($knownHostsFile)) {
                    touch($knownHostsFile);
                    chmod($knownHostsFile, 0600);
                }

                // Copy first CSV file with proper SSH options
                $scpCommand1 = "scp -i $sshKey -F $sshConfig -o StrictHostKeyChecking=no -o UserKnownHostsFile=" . escapeshellarg($knownHostsFile) . " " . escapeshellarg($csvFilePath1) . " $remoteServer:$remotePath/ 2>&1";
                $scpOutput1 = shell_exec($scpCommand1);


                // Log SCP operations for debugging
                file_put_contents($logFile, date('Y-m-d H:i:s') . " - SCP Copy 1: $scpCommand1\nOutput: $scpOutput1\n", FILE_APPEND);

                // Wait a bit more to ensure files are fully transferred
                sleep(1);
            } else {
                // Log error if files don't exist or are empty
                $errorMsg = date('Y-m-d H:i:s') . " - ERROR: CSV files not ready after $maxRetries retries!\n";
                $errorMsg .= "File 1 exists: " . (file_exists($csvFilePath1) ? 'YES' : 'NO') . " - $csvFilePath1\n";
                $errorMsg .= "File 1 size: " . (file_exists($csvFilePath1) ? filesize($csvFilePath1) : 'N/A') . " bytes\n";

                file_put_contents($logFile, $errorMsg, FILE_APPEND);
            }

            // Send email with both CSV attachments 
            $attachments = 'daily_tt_csv_report.csv';
            $response = CustomHelpers::sendMailWithFileAttachDailyAutoMail($to, $cc, $subject, $final_mail, $attachments);
        } catch (\Throwable $th) {
            \Log::error('Daily TT Combined Report Error', [
                'message' => $th->getMessage(),
                'line' => $th->getLine(),
            ]);
        }
    }


    //CSV generation for SLA report
    public function generateSlaCsvForDate()
    {
        // Get all child alarm IDs to exclude
        $yesterdayDate = Carbon::yesterday(); // actual date
        $date = $yesterdayDate->format('Y-m-d'); // for query
        $alarmIds = ChildAlarms::pluck('ALARM_ID');


        $data = MTX_Alarm::select(
            'mtx_tbl_nds_alarm.MTX_HPSM_TT',

            DB::raw('MIN(mtx_tbl_nds_alarm.id) as id'),

            'mtx_tbl_nds_alarm.CATEGORY',
            'mtx_tbl_nds_alarm.MTX_NSSID',
            'mtx_tbl_nds_alarm.MTX_NODE_NAME',
            'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
            'mtx_tbl_nds_alarm.rca_name',

            DB::raw('MIN(mtx_tbl_nds_alarm.created_at) as alarm_created_at'),

            DB::raw('MIN(mtx_tbl_nds_alarm.MTX_ALARM_END_DATE) as MTX_ALARM_END_DATE'),
            DB::raw('MIN(mtx_tbl_nds_alarm.MTX_ALARM_START_DATE) as MTX_ALARM_START_DATE'),
            DB::raw('MIN(mtx_tbl_nds_alarm.MTX_HPSM_TT_CREATION_DATE) as MTX_HPSM_TT_CREATION_DATE'),

            'mtx_tbl_nds_alarm.IP_VENDOR',
            'mtx_tbl_nds_alarm.RCA',

            'tbl_esclation_matrix.SITE_TYPE',
            'tbl_esclation_matrix.Site_Name',

            DB::raw('MAX(mtx_tbl_nds_alarm.MTX_MTTR) as MTX_MTTR'),

            DB::raw('MIN(mtx_tbl_nds_alarm.ClosedTime) as ClosedTime')
        )

            ->with([
                'callHistory' => function ($q) {
                    $q->select(
                        'call_history_id',
                        'HPSM_TT',
                        'SDTT_ID',
                        'USER_ID',
                        'person_level',
                        'call_duration',
                        'just_spoke_reason',
                        'just_spoke_level',
                        'created_at',
                        'event'
                    )->orderBy('created_at', 'asc');
                },

                'callHistory.user' => function ($q) {
                    $q->select('USER_ID', 'FULL_NAME');
                }
            ])

            ->leftJoin(
                'tbl_esclation_matrix',
                'mtx_tbl_nds_alarm.MTX_NSSID',
                '=',
                'tbl_esclation_matrix.NSS_ID'
            )

            ->whereNotIn('mtx_tbl_nds_alarm.id', $alarmIds)

            ->where('mtx_tbl_nds_alarm.Domain', 'BSS')

            // ->whereNotIn(
            //     'tbl_esclation_matrix.SITE_TYPE',
            //     ['MTX', 'HUB']
            // )

            ->whereRaw("
                UPPER(tbl_esclation_matrix.SITE_TYPE) NOT LIKE '%HUB%'
            ")
            ->whereRaw("
                UPPER(tbl_esclation_matrix.SITE_TYPE) != 'MTX'
            ")

            ->where(function ($q) {
                $q->where('mtx_tbl_nds_alarm.IS_BUNCH_TT', 'NO')
                    ->orWhereNull('mtx_tbl_nds_alarm.IS_BUNCH_TT');
            })

            ->whereDate('mtx_tbl_nds_alarm.CREATED_AT', $date)

            ->groupBy(
                'mtx_tbl_nds_alarm.MTX_HPSM_TT',
                'mtx_tbl_nds_alarm.CATEGORY',
                'mtx_tbl_nds_alarm.MTX_NSSID',
                'mtx_tbl_nds_alarm.MTX_NODE_NAME',
                'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                'mtx_tbl_nds_alarm.rca_name',
                'mtx_tbl_nds_alarm.IP_VENDOR',
                'mtx_tbl_nds_alarm.RCA',
                'tbl_esclation_matrix.SITE_TYPE',
                'tbl_esclation_matrix.Site_Name'
            )

            ->get();


        $csvFileName = "daily_tt_csv_report.csv";

        $csvDirectory = public_path('csvAttech');

        // Check if the directory exists, create it if not
        if (!is_dir($csvDirectory)) {
            mkdir($csvDirectory, 0755, true); // Create the directory if it doesn't exist
        }

        // echo '<br> ===> csvFileNameq ==> ' . $csvFileName;

        $csvFilePath = $csvDirectory . DIRECTORY_SEPARATOR . $csvFileName;
        // ✅ OLD CSV DELETE
        if (file_exists($csvFilePath)) {
            unlink($csvFilePath);
        }

        $tempFilePath = $csvFilePath . '.tmp';

        $file = fopen($tempFilePath, 'w');

        // CSV header — same column order as buildDailyTtSlaRowDataWorksheetHeaders() / SLA summary XLS detail sheet
        fputcsv($file, [
            'Category',
            'HPSM_TT',
            'Circle',
            'Node Name',
            'NSSID',
            'RCA Name',
            'Site Type',
            'Site Name',
            'IP Vendor',
            'RCS SMS',
            'DT Start Time',
            'HPSMTT TT Start Time',
            'SD Creation Time',
            'DT End Time',
            'SD Closure Time',
            'Duration ( SD Creation Time - SD Closure Time)',
            'Duration ( DT End time - DT Start Time)',
            'Duration ( DT Start Time - HPSM TT Start Time)',
            'SLA Status',
            'CC MTR',
            'HPSM MTR',
            'Total Attempt Call',
            'Total Answered Call',
            'No. of Level Attempted',
            'No. of Level to be Attempted',
            'Can be escalated till level',
            '% SLA met',
            '1.5',
            'PERSON1',
            'PERSON2',
            'PERSON3',
            'PERSON4',
            'PERSON5',
            'PERSON6',
            'PERSON7',
            'PERSON8',
            'PERSON9',
            'PERSON10',
            'PERSON11',
            'PERSON12',
            'Just Spoke Level',
            'Just Spoke Reason',
            'Last Call Attempted',
            'Login'

        ]);

        // Write rows
        foreach ($data as $row) {
            $userName = '-';

            // Calculate durations (with null checks)
            $sdCreationTime = Carbon::parse($row->alarm_created_at);
            $sdClosureTime = optional($row->ClosedTime) ? Carbon::parse($row->ClosedTime) : null;
            $dtStartTime = optional($row->MTX_ALARM_START_DATE) ? Carbon::parse($row->MTX_ALARM_START_DATE) : null;
            $dtEndTime = optional($row->MTX_ALARM_END_DATE) ? Carbon::parse($row->MTX_ALARM_END_DATE) : null;
            $hpsmTTStartTime = optional($row->MTX_HPSM_TT_CREATION_DATE) ? Carbon::parse($row->MTX_HPSM_TT_CREATION_DATE) : null;

            $mtrMin = ($sdCreationTime && $sdClosureTime) ? $sdCreationTime->diffInMinutes($sdClosureTime) : 0;

            $duration_sd_creation_to_closure = 0;

            if ($sdCreationTime && $sdClosureTime) {
                $duration_sd_creation_to_closure = $sdCreationTime->diffInMinutes($sdClosureTime, false); // ✅ IMPORTANT
            }

            // ❌ invalid skip
            if (!$sdClosureTime || $duration_sd_creation_to_closure < 0) {
                continue;
            }

            // SLA level metrics — must match buildDailyTtSlaSummaryAndDetailRowsForDate()
            $requiredLevels = in_array($row->SITE_TYPE, ['STRATEGIC', 'MTX'], true)
                ? range(1, 11)
                : range(1, 5);
            $validLevels = [];
            if ($row->callHistory && $row->callHistory->count()) {
                $createdAt = Carbon::parse($row->alarm_created_at);
                $validLevels = $row->callHistory
                    ->filter(function ($c) use ($createdAt) {
                        return $c->call_duration > 0
                            && Carbon::parse($c->created_at)->diffInMinutes($createdAt) <= 20;
                    })
                    ->pluck('person_level')
                    ->map(function ($l) {
                        return (int) filter_var($l, FILTER_SANITIZE_NUMBER_INT);
                    })
                    ->unique()
                    ->values()
                    ->all();

                $firstCall = $row->callHistory->first();
                if ($firstCall && $firstCall->USER_ID && $firstCall->user) {
                    $userName = $firstCall->user->FULL_NAME ?? '-';
                }
            }

            $requiredCount = count($requiredLevels);
            $levelsAttemptedCount = count($validLevels);
            $canEscalatedTillLevel = (int) floor((float) $duration_sd_creation_to_closure / self::DAILY_TT_ESCALATION_DIVISOR_MINUTES);
            $slaStatus = $this->dailyTtSlaStatusFromMinCap($levelsAttemptedCount, $requiredCount, $canEscalatedTillLevel);
            $pctSlaMetDisplay = round($this->dailyTtPercentSlaMetFromExcelRatio($levelsAttemptedCount, $requiredCount, $canEscalatedTillLevel), 2);

            $duration_dt_end_to_start = $dtStartTime && $dtEndTime ? $dtStartTime->diffInMinutes($dtEndTime) : 0;
            $duration_dt_start_to_hpsm_tt = $dtStartTime && $hpsmTTStartTime ? $hpsmTTStartTime->diffInMinutes($dtStartTime) : 0;

            // Extract call history details
            $totalAttemptCall = $row->callHistory->count();
            $totalAnsweredCall = $row->callHistory
                ->filter(function ($c) {
                    return strtoupper($c->event ?? '') === 'CONNECTED'
                        && ($c->call_duration === null || $c->call_duration > 0);
                })
                ->count() > 0 ? 1 : 0;

            $personDetails = array_fill(1, 12, '-');


            $lastCallAttempted = '-';
            $justSpokeLevel = '-';
            $justSpokeReason = '-';


            foreach ($row->callHistory as $call) {

                $level = (int) filter_var($call->person_level, FILTER_SANITIZE_NUMBER_INT);

                if ($level >= 1 && $level <= 12) {
                    $personDetails[$level] = 'Yes';
                }

                if ($call->call_duration > 0) {
                    $lastCallAttempted = optional($call->created_at)->format('d-M H:i') ?? '-';
                    $justSpokeLevel  = $call->just_spoke_level ?: '-';
                    $justSpokeReason = $call->just_spoke_reason ?: '-';
                }
            }



            // Format dates - with null checks
            $SDStartTime         = $dtStartTime ? $dtStartTime->format('d-M H:i') : '-';
            $hpsmttCreateTime = $hpsmTTStartTime ? $hpsmTTStartTime->format('d-M H:i') : '-';
            $ccCreateTime     = $sdCreationTime->format('d-M H:i');
            $dtEndTime   = $dtEndTime ? $dtEndTime->format('d-M H:i') : '-';
            $sdttCloserTime   = $sdClosureTime ? $sdClosureTime->format('d-M H:i') : '-';

            // Calculate MTR (HPSM MTR) - check if ClosedTime exists
            $MTR = '-';
            if ($sdClosureTime) {
                $totalMinutes = $sdClosureTime->diffInMinutes($sdCreationTime);
                $hours   = intdiv($totalMinutes, 60);
                $minutes = $totalMinutes % 60;
                $MTR     = sprintf("%02dh %02dm", $hours, $minutes);
            }

            // Ensure we have 11 person entries

            fputcsv($file, [
                $row->CATEGORY,
                $row->MTX_HPSM_TT,
                $row->MTX_SPAN_CIR_NAME,
                $row->MTX_NODE_NAME,
                $row->MTX_NSSID,
                $row->rca_name,
                $row->SITE_TYPE,
                $row->Site_Name,
                $row->IP_VENDOR,
                $row->rca_name ?? '',
                $SDStartTime,
                $hpsmttCreateTime,
                $ccCreateTime,
                $dtEndTime,
                $sdttCloserTime,
                $duration_sd_creation_to_closure,
                $duration_dt_end_to_start,
                $duration_dt_start_to_hpsm_tt,
                $slaStatus,
                $MTR,
                $row->MTX_MTTR,
                // sprintf('%02dh %02dm', intdiv($mtrMin, 60), $mtrMin % 60),
                $totalAttemptCall,
                $totalAnsweredCall,
                (int) $levelsAttemptedCount,
                (int) $requiredCount,
                (int) $canEscalatedTillLevel,
                (float) $pctSlaMetDisplay,
                $slaStatus,
                $personDetails[1] ?? '',
                $personDetails[2] ?? '',
                $personDetails[3] ?? '',
                $personDetails[4] ?? '',
                $personDetails[5] ?? '',
                $personDetails[6] ?? '',
                $personDetails[7] ?? '',
                $personDetails[8] ?? '',
                $personDetails[9] ?? '',
                $personDetails[10] ?? '',
                $personDetails[11] ?? '',
                $personDetails[12] ?? '',
                $justSpokeLevel,
                $justSpokeReason,
                $lastCallAttempted,

                $userName ?? '-'

            ]);
        }

        fclose($file);
        rename($tempFilePath, $csvFilePath);



        return $csvFilePath;
    }

    // public function dailyTTNSSAlarmReport()
    // {

    //     $this->generateSlaCsvNSAForDate();
    //     try {




    //         /* ===========================
    //         * COMMON DATE
    //         * =========================== */
    //         $reportDate = \Carbon\Carbon::yesterday()->toDateString();

    //         $validRca = [

    //             'PAC fail (Common Alarm)',
    //             'PAC Input fail',
    //             'High Room Temperature',
    //             'Battery Voltage Low / LOW DC',
    //             'Fire Alarm',
    //             'DG Fail To Start',
    //             'UPS Mains Fail',
    //             'Intelisplit Input Fail',
    //             'UCS Input fail',
    //             'UPS Rectifier Module Fail / UPS Inverter Fail',
    //             'Load on UPS battery',
    //             'UPS Low Battery',
    //             'UPS Breaker / Fuse Fail',
    //             'Node Down',
    //             'MUX Communication Fail',
    //             'CRV Input Fail',
    //             'PAC fail',

    //         ];

    //         /* =====================================================
    //     //         * 1️⃣ DAILY TT ALARM SUMMARY (SITE TYPE)
    //     //         * ===================================================== */

    //         $matrixAgg = DB::table('tbl_esclation_matrix')
    //             ->select('NSS_ID', DB::raw('MAX(site_type) as site_type'))
    //             ->groupBy('NSS_ID');

    //         $rows = DB::table('mtx_tbl_nds_alarm as a')
    //             ->leftJoinSub($matrixAgg, 'em', function ($join) {
    //                 $join->on('em.NSS_ID', '=', 'a.MTX_NSSID');
    //             })
    //             ->select(
    //                 'a.rca_name',
    //                 DB::raw("COUNT(a.id) AS MTX_COUNT")
    //             )

    //             ->whereDate('a.CREATED_AT', $reportDate)
    //             ->whereNotNull('a.MTX_HPSM_TT')
    //             ->where(function ($q) {
    //                 $q->where('a.IS_BUNCH_TT', 'NO')
    //                     ->orWhereNull('a.IS_BUNCH_TT');
    //             })
    //             ->whereIn('a.rca_name', $validRca)
    //             ->groupBy('a.rca_name')
    //             ->orderBy('a.rca_name')
    //             ->get();
    //         $alarmCounts = $rows->pluck('MTX_COUNT', 'rca_name');


    //         $mail_content_1 = '
    //         <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;">
    //             Daily All Report Summary - ' . $reportDate . '
    //         </h3>
    //         <table border="1" cellpadding="6" cellspacing="0" width="100%">
    //             <tr style="background:#17A2B8;color:#fff;">
    //                 <th>Alarm Name</th>
    //                 <th>MTX</th>
    //                 <th>Total</th>
    //             </tr>';

    //         $grandTotal = 0;

    //         foreach ($validRca as $alarmName) {

    //             $count = $alarmCounts[$alarmName] ?? 0;   // ← default 0 if missing

    //             $mail_content_1 .= "<tr>
    //                 <td>$alarmName</td>
    //                 <td>$count</td>
    //                 <td>$count</td>
    //             </tr>";

    //                         $grandTotal += $count;
    //                     }

    //                     $mail_content_1 .= "
    //         <tr style='font-weight:bold;background:#17A2B8;color:#fff;'>
    //             <td>Grand Total</td>
    //             <td>$grandTotal</td>
    //             <td>$grandTotal</td>
    //         </tr>";

    //         $mail_content_1 .= '</table>';



    //         /* =====================================================
    //     // * 3️⃣ TOTAL CALLS INITIATED FOR TT CREATED
    //     //         * ===================================================== */

    //         $personLevels = ['L1', 'L2', 'L3', 'L4', 'L5', 'L6', 'L7', 'L8', 'L9', 'L10', 'L11'];

    //         // Fetch call data with site type
    //         $callData = DB::table('call_history as ch')
    //             ->join('mtx_tbl_nds_alarm as mtx', 'ch.HPSM_TT', '=', 'mtx.MTX_HPSM_TT')
    //             ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'mtx.MTX_NSSID')
    //             ->whereDate('mtx.CREATED_AT', $reportDate)
    //             ->whereIn('mtx.rca_name', $validRca)
    //             ->whereIn('ch.person_level', $personLevels)
    //             ->select(
    //                 'mtx.rca_name',
    //                 'ch.person_level',
    //                 DB::raw('UPPER(em.site_type) as site_type'),

    //             )

    //             ->get();

    //         // dd($callData);


    //         // Initialize report structure
    //         $callReport = [];
    //         foreach ($validRca as $alarm) {
    //             foreach ($personLevels as $lvl) {
    //                 $callReport[$alarm][$lvl]['HUB'] = 0;
    //                 $callReport[$alarm][$lvl]['STRATEGIC'] = 0;
    //             }
    //         }

    //         // Fill call counts
    //         foreach ($callData as $row) {
    //             $lvl = strtoupper($row->person_level);
    //             $site = $row->site_type ?? 'STRATEGIC'; // default STRATEGIC if null
    //             $callReport[$row->rca_name][$lvl][$site] = $row->cnt;
    //         }

    //         // Initialize grand totals
    //         $grandCallTotal = [];
    //         foreach ($personLevels as $lvl) {
    //             $grandCallTotal[$lvl]['HUB'] = 0;
    //             $grandCallTotal[$lvl]['STRATEGIC'] = 0;
    //             $grandCallTotal[$lvl]['TOTAL'] = 0;
    //         }
    //         $grandCallTotal['TOTAL_ALL'] = 0;

    //         // Build table
    //         $mail_content_3 = '
    //         <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;margin-top:25px;">
    //             Total Calls Initiated for TT Created
    //         </h3>
    //         <table border="1" cellpadding="5" cellspacing="0" width="100%" style="font-size:11px;text-align:center;">
    //         <tr style="background:#17A2B8;color:#fff;">
    //             <th rowspan="2">Alarm</th>';

    //         foreach ($personLevels as $lvl) {
    //             $mail_content_3 .= "<th colspan='3'>{$lvl}</th>";
    //         }
    //         $mail_content_3 .= "<th colspan='3'>Total</th></tr>";

    //         $mail_content_3 .= '<tr style="background:#17A2B8;color:#fff;">';
    //         foreach ($personLevels as $lvl) {
    //             $mail_content_3 .= "<th>H</th><th>S</th><th>T</th>";
    //         }
    //         $mail_content_3 .= "<th>H</th><th>S</th><th>T</th></tr>";

    //         // Rows
    //         foreach ($validRca as $alarm) {
    //             $mail_content_3 .= "<tr><td>{$alarm}</td>";
    //             $rowTotalHub = $rowTotalStr = 0;

    //             foreach ($personLevels as $lvl) {
    //                 $hub = $callReport[$alarm][$lvl]['HUB'];
    //                 $str = $callReport[$alarm][$lvl]['STRATEGIC'];
    //                 $total = $hub + $str;

    //                 $grandCallTotal[$lvl]['HUB'] += $hub;
    //                 $grandCallTotal[$lvl]['STRATEGIC'] += $str;
    //                 $grandCallTotal[$lvl]['TOTAL'] += $total;

    //                 $rowTotalHub += $hub;
    //                 $rowTotalStr += $str;

    //                 $mail_content_3 .= "<td>{$hub}</td><td>{$str}</td><td>{$total}</td>";
    //             }

    //             $rowTotalAll = $rowTotalHub + $rowTotalStr;
    //             $grandCallTotal['TOTAL_ALL'] += $rowTotalAll;

    //             $mail_content_3 .= "<td>{$rowTotalHub}</td><td>{$rowTotalStr}</td><td>{$rowTotalAll}</td></tr>";
    //         }

    //         // Grand total row
    //         $mail_content_3 .= '<tr style="font-weight:bold;background:#17A2B8;color:#fff;"><td>Grand Total</td>';
    //         $gHub = $gStr = $gTotal = 0;
    //         foreach ($personLevels as $lvl) {
    //             $hub = $grandCallTotal[$lvl]['HUB'];
    //             $str = $grandCallTotal[$lvl]['STRATEGIC'];
    //             $total = $grandCallTotal[$lvl]['TOTAL'];

    //             $gHub += $hub;
    //             $gStr += $str;
    //             $gTotal += $total;

    //             $mail_content_3 .= "<td>{$hub}</td><td>{$str}</td><td>{$total}</td>";
    //         }
    //         $mail_content_3 .= "<td>{$gHub}</td><td>{$gStr}</td><td>{$gTotal}</td></tr>";
    //         $mail_content_3 .= '</table>';


    //         /* =====================================================
    //             * 4️⃣ TT CLOSED WITH DURATION RANGE
    //             * ===================================================== */
    //         /* =====================================================
    //                 * TT CLOSED WITH DURATION RANGE (H/S/T)
    //                 * ===================================================== */


    //         $closed = DB::table('mtx_tbl_nds_alarm as a')
    //             ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'a.MTX_NSSID')
    //             ->whereDate('ClosedTime', $reportDate)
    //             ->whereIn('rca_name', $validRca)
    //             ->whereRaw("
    //         NOT (
    //             UPPER(em.site_type) = 'HUB'
    //             AND a.rca_name IN ('RCA: AC_FAIL', 'RCA: DG_FAIL_TO_START', 'RCA: RECTIFIER_FAIL')
    //         )
    //     ")
    //             ->select(
    //                 'a.rca_name',
    //                 DB::raw('TIMESTAMPDIFF(MINUTE, CREATED_AT, ClosedTime) as d'),
    //                 DB::raw('UPPER(em.site_type) as site_type')
    //             )
    //             ->get();


    //         /* ===============================
    //         * INIT ARRAY
    //         * =============================== */
    //         $duration = [];
    //         foreach ($validRca as $a) {
    //             $duration[$a] = [
    //                 'lt5_HUB' => 0,
    //                 'lt5_STRATEGIC' => 0,
    //                 'lt5_TOTAL' => 0,
    //                 '5_10_HUB' => 0,
    //                 '5_10_STRATEGIC' => 0,
    //                 '5_10_TOTAL' => 0,
    //                 '10_20_HUB' => 0,
    //                 '10_20_STRATEGIC' => 0,
    //                 '10_20_TOTAL' => 0,
    //                 'gt20_HUB' => 0,
    //                 'gt20_STRATEGIC' => 0,
    //                 'gt20_TOTAL' => 0,
    //                 'total_HUB' => 0,
    //                 'total_STRATEGIC' => 0,
    //                 'total_TOTAL' => 0
    //             ];
    //         }

    //         /* ===============================
    //         * FILL DATA
    //         * =============================== */
    //         foreach ($closed as $c) {
    //             $site = ($c->site_type === 'HUB') ? 'HUB' : 'STRATEGIC';

    //             if ($c->d < 5) {
    //                 $duration[$c->rca_name]["lt5_{$site}"]++;
    //                 $duration[$c->rca_name]['lt5_TOTAL']++;
    //             } elseif ($c->d < 10) {
    //                 $duration[$c->rca_name]["5_10_{$site}"]++;
    //                 $duration[$c->rca_name]['5_10_TOTAL']++;
    //             } elseif ($c->d < 20) {
    //                 $duration[$c->rca_name]["10_20_{$site}"]++;
    //                 $duration[$c->rca_name]['10_20_TOTAL']++;
    //             } else {
    //                 $duration[$c->rca_name]["gt20_{$site}"]++;
    //                 $duration[$c->rca_name]['gt20_TOTAL']++;
    //             }

    //             $duration[$c->rca_name]["total_{$site}"]++;
    //             $duration[$c->rca_name]['total_TOTAL']++;
    //         }

    //         /* ===============================
    //         * GRAND TOTAL INIT
    //         * =============================== */
    //         $grandDuration = [];
    //         foreach (['lt5', '5_10', '10_20', 'gt20', 'total'] as $r) {
    //             $grandDuration["{$r}_HUB"] = 0;
    //             $grandDuration["{$r}_STRATEGIC"] = 0;
    //             $grandDuration["{$r}_TOTAL"] = 0;
    //         }

    //         /* ===============================
    //         * BUILD TABLE
    //         * =============================== */
    //         $mail_content_4 = '
    //         <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;margin-top:25px;">
    //             TT Closed with Duration Range
    //         </h3>
    //         <table border="1" cellpadding="5" cellspacing="0" width="100%" style="font-size:11px;text-align:center;">
    //         <tr style="background:#17A2B8;color:#fff;">
    //             <th rowspan="2">Alarm</th>
    //             <th colspan="3"><5</th>
    //             <th colspan="3">5 – 10</th>
    //             <th colspan="3">10 – 20</th>
    //             <th colspan="3">>20</th>
    //             <th colspan="3">Total</th>
    //         </tr>
    //         <tr style="background:#17A2B8;color:#fff;">
    //             <th>H</th><th>S</th><th>T</th>
    //             <th>H</th><th>S</th><th>T</th>
    //             <th>H</th><th>S</th><th>T</th>
    //             <th>H</th><th>S</th><th>T</th>
    //             <th>H</th><th>S</th><th>T</th>
    //         </tr>';

    //         /* ===============================
    //         * ROWS
    //         * =============================== */
    //         foreach ($validRca as $a) {
    //             $d = $duration[$a];

    //             foreach ($grandDuration as $k => $v) {
    //                 $grandDuration[$k] += $d[$k];
    //             }

    //             $mail_content_4 .= "<tr>
    //                 <td>$a</td>
    //                 <td>{$d['lt5_HUB']}</td><td>{$d['lt5_STRATEGIC']}</td><td>{$d['lt5_TOTAL']}</td>
    //                 <td>{$d['5_10_HUB']}</td><td>{$d['5_10_STRATEGIC']}</td><td>{$d['5_10_TOTAL']}</td>
    //                 <td>{$d['10_20_HUB']}</td><td>{$d['10_20_STRATEGIC']}</td><td>{$d['10_20_TOTAL']}</td>
    //                 <td>{$d['gt20_HUB']}</td><td>{$d['gt20_STRATEGIC']}</td><td>{$d['gt20_TOTAL']}</td>
    //                 <td>{$d['total_HUB']}</td><td>{$d['total_STRATEGIC']}</td><td>{$d['total_TOTAL']}</td>
    //             </tr>";
    //         }

    //         /* ===============================
    //         * GRAND TOTAL ROW
    //         * =============================== */
    //         $mail_content_4 .= "<tr style='font-weight:bold;background:#17A2B8;color:#fff;'>
    //             <td>Grand Total</td>
    //             <td>{$grandDuration['lt5_HUB']}</td><td>{$grandDuration['lt5_STRATEGIC']}</td><td>{$grandDuration['lt5_TOTAL']}</td>
    //             <td>{$grandDuration['5_10_HUB']}</td><td>{$grandDuration['5_10_STRATEGIC']}</td><td>{$grandDuration['5_10_TOTAL']}</td>
    //             <td>{$grandDuration['10_20_HUB']}</td><td>{$grandDuration['10_20_STRATEGIC']}</td><td>{$grandDuration['10_20_TOTAL']}</td>
    //             <td>{$grandDuration['gt20_HUB']}</td><td>{$grandDuration['gt20_STRATEGIC']}</td><td>{$grandDuration['gt20_TOTAL']}</td>
    //             <td>{$grandDuration['total_HUB']}</td><td>{$grandDuration['total_STRATEGIC']}</td><td>{$grandDuration['total_TOTAL']}</td>
    //         </tr>";

    //         $mail_content_4 .= '</table>';



    //         /* =====================================================
    //         //* 5️⃣ NUMBER OF CALLS INITIATED FOR TT CLOSED (CALL BASED)
    //         //* ===================================================== */

    //         /* =====================================================
    //         * Number of Calls Initiated for TT Closed with Duration Range (H | S | T)
    //         * ===================================================== */

    //         $openTT = DB::table('mtx_tbl_nds_alarm as a')
    //             ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'a.MTX_NSSID')
    //             ->where('a.CURRENT_STATUS', 'OPEN')
    //             ->whereDate('a.record_update_time', $reportDate)
    //             ->whereIn('a.rca_name', $validRca)
    //             ->select(
    //                 'a.rca_name',

    //                 // HUB count completely blocked for specific RCA
    //                 DB::raw("
    //                         SUM(
    //                             CASE 
    //                                 WHEN TRIM(UPPER(em.site_type))='HUB'
    //                                     AND a.rca_name NOT IN ('RCA: AC_FAIL','RCA: DG_FAIL_TO_START','RCA: RECTIFIER_FAIL')
    //                                 THEN 1 
    //                                 ELSE 0 
    //                             END
    //                         ) AS H
    //                     "),

    //                 // STRATEGIC count always same
    //                 DB::raw("
    //                         SUM(
    //                             CASE 
    //                                 WHEN TRIM(UPPER(em.site_type))!='HUB' THEN 1 
    //                                 ELSE 0 
    //                             END
    //                         ) AS S
    //                     "),

    //                 DB::raw("COUNT(*) as T")
    //             )
    //             ->groupBy('a.rca_name')
    //             ->get()
    //             ->keyBy('rca_name')
    //             ->toArray();


    //         // 🔹 INIT ARRAY
    //         $callDuration = [];
    //         foreach ($validRca as $a) {
    //             $callDuration[$a] = [
    //                 'lt5_H' => 0,
    //                 'lt5_S' => 0,
    //                 'lt5_T' => 0,
    //                 '5_10_H' => 0,
    //                 '5_10_S' => 0,
    //                 '5_10_T' => 0,
    //                 '10_20_H' => 0,
    //                 '10_20_S' => 0,
    //                 '10_20_T' => 0,
    //                 'gt20_H' => 0,
    //                 'gt20_S' => 0,
    //                 'gt20_T' => 0,
    //                 'total_H' => 0,
    //                 'total_S' => 0,
    //                 'total_T' => 0,
    //             ];
    //         }

    //         // 🔹 GRAND TOTAL INIT
    //         $grand = [];
    //         foreach (
    //             [
    //                 'lt5',
    //                 '5_10',
    //                 '10_20',
    //                 'gt20',
    //                 'total'
    //             ] as $r
    //         ) {
    //             $grand["{$r}_H"] = 0;
    //             $grand["{$r}_S"] = 0;
    //             $grand["{$r}_T"] = 0;
    //         }

    //         $grandOpen = ['H' => 0, 'S' => 0, 'T' => 0];

    //         // 🔹 FETCH CLOSED TTs WITH SITE TYPE
    //         $callsClosed = DB::table('call_history as ch')
    //             ->join('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
    //             ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'mtx.MTX_NSSID')
    //             ->whereDate('mtx.ClosedTime', $reportDate)
    //             ->whereIn('mtx.rca_name', $validRca)
    //             ->select(
    //                 'mtx.MTX_UT_ID',
    //                 'mtx.rca_name',

    //                 DB::raw('TIMESTAMPDIFF(MINUTE, mtx.CREATED_AT, mtx.ClosedTime) as d'),

    //                 DB::raw("
    //             CASE 
    //                 WHEN UPPER(em.site_type) = 'HUB'
    //                     AND mtx.rca_name NOT IN ('RCA: AC_FAIL','RCA: DG_FAIL_TO_START','RCA: RECTIFIER_FAIL')
    //                 THEN 'H' 
    //                 ELSE 'S' 
    //             END AS site
    //         ")
    //             )
    //             ->groupBy(
    //                 'mtx.MTX_UT_ID',
    //                 'mtx.rca_name',
    //                 'mtx.CREATED_AT',
    //                 'mtx.ClosedTime',
    //                 'em.site_type'
    //             )
    //             ->get();


    //         // 🔹 BUCKET LOGIC
    //         foreach ($callsClosed as $c) {

    //             $s = $c->site;

    //             if ($c->d < 5)       $b = 'lt5';
    //             elseif ($c->d < 10)  $b = '5_10';
    //             elseif ($c->d < 20)  $b = '10_20';
    //             else                 $b = 'gt20';

    //             $callDuration[$c->rca_name]["{$b}_{$s}"]++;
    //             $callDuration[$c->rca_name]["{$b}_T"]++;

    //             $callDuration[$c->rca_name]["total_{$s}"]++;
    //             $callDuration[$c->rca_name]["total_T"]++;
    //         }

    //         // 🔹 BUILD HTML
    //         $mail_content_5 = '
    //             <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;margin-top:25px;">
    //                 Number of Calls Initiated for TT Closed with Duration Range
    //             </h3>

    //             <table border="1" cellpadding="5" cellspacing="0" width="100%" style="font-size:11px;">
    //             <tr style="background:#17A2B8;color:#fff;">
    //                 <th rowspan="2">Alarm</th>
    //                 <th colspan="3"><5</th>
    //                 <th colspan="3">5 - 10</th>
    //                 <th colspan="3">10 - 20</th>
    //                 <th colspan="3">>20</th>
    //                 <th colspan="3">Open TT</th>
    //                 <th colspan="3">Total</th>
    //             </tr>
    //             <tr style="background:#17A2B8;color:#fff;">
    //                 <th>H</th><th>S</th><th>T</th>
    //                 <th>H</th><th>S</th><th>T</th>
    //                 <th>H</th><th>S</th><th>T</th>
    //                 <th>H</th><th>S</th><th>T</th>
    //                 <th>H</th><th>S</th><th>T</th>
    //                 <th>H</th><th>S</th><th>T</th>
    //             </tr>';

    //         // 🔹 ROWS
    //         foreach ($validRca as $a) {

    //             $d = $callDuration[$a];
    //             $o = $openTT[$a] ?? (object)['H' => 0, 'S' => 0, 'T' => 0];

    //             foreach ($grand as $k => $v) $grand[$k] += $d[$k];
    //             $grandOpen['H'] += $o->H;
    //             $grandOpen['S'] += $o->S;
    //             $grandOpen['T'] += $o->T;

    //             $mail_content_5 .= "
    //                 <tr>
    //                     <td>$a</td>
    //                     <td>{$d['lt5_H']}</td><td>{$d['lt5_S']}</td><td>{$d['lt5_T']}</td>
    //                     <td>{$d['5_10_H']}</td><td>{$d['5_10_S']}</td><td>{$d['5_10_T']}</td>
    //                     <td>{$d['10_20_H']}</td><td>{$d['10_20_S']}</td><td>{$d['10_20_T']}</td>
    //                     <td>{$d['gt20_H']}</td><td>{$d['gt20_S']}</td><td>{$d['gt20_T']}</td>
    //                     <td>{$o->H}</td><td>{$o->S}</td><td>{$o->T}</td>
    //                     <td>{$d['total_H']}</td><td>{$d['total_S']}</td><td>{$d['total_T']}</td>
    //                 </tr>";
    //         }

    //         // 🔹 GRAND TOTAL ROW
    //         $mail_content_5 .= "
    //             <tr style='font-weight:bold;background:#17A2B8;color:#fff;'>
    //                 <td>Grand Total</td>
    //                 <td>{$grand['lt5_H']}</td><td>{$grand['lt5_S']}</td><td>{$grand['lt5_T']}</td>
    //                 <td>{$grand['5_10_H']}</td><td>{$grand['5_10_S']}</td><td>{$grand['5_10_T']}</td>
    //                 <td>{$grand['10_20_H']}</td><td>{$grand['10_20_S']}</td><td>{$grand['10_20_T']}</td>
    //                 <td>{$grand['gt20_H']}</td><td>{$grand['gt20_S']}</td><td>{$grand['gt20_T']}</td>
    //                 <td>{$grandOpen['H']}</td><td>{$grandOpen['S']}</td><td>{$grandOpen['T']}</td>
    //                 <td>{$grand['total_H']}</td><td>{$grand['total_S']}</td><td>{$grand['total_T']}</td>
    //             </tr>
    //             </table>";




    //         /* =====================================================
    //             * 2️⃣ TT COUNT BY CALL LEVEL (L1–L11 YES/NO) WITH H/S/T
    //             * ===================================================== */



    //         $ttsRaw = DB::table('mtx_tbl_nds_alarm as a')
    //             ->leftJoin('call_history as c', 'c.HPSM_TT', '=', 'a.MTX_HPSM_TT')
    //             ->leftJoin('tbl_esclation_matrix as em', 'em.NSS_ID', '=', 'a.MTX_NSSID')
    //             ->select(
    //                 'a.MTX_HPSM_TT',
    //                 'a.rca_name',
    //                 'c.person_level',
    //                 DB::raw('UPPER(em.site_type) as site_type')
    //             )
    //             ->whereDate('a.CREATED_AT', $reportDate)
    //             ->whereIn('a.rca_name', $validRca)

    //             // 🔥 HUB not allowed for 3 specific RCA
    //             ->whereRaw("
    //         NOT (
    //             UPPER(em.site_type) = 'HUB'
    //             AND a.rca_name IN ('RCA: AC_FAIL', 'RCA: DG_FAIL_TO_START', 'RCA: RECTIFIER_FAIL')
    //         )
    //     ")

    //             ->where(function ($q) {
    //                 $q->where('a.IS_BUNCH_TT', 'NO')
    //                     ->orWhereNull('a.IS_BUNCH_TT');
    //             })
    //             ->get();

    //         $tts = [];
    //         foreach ($ttsRaw as $row) {
    //             $tt = $row->MTX_HPSM_TT;
    //             if (!isset($tts[$tt])) {
    //                 $tts[$tt] = ['rca_name' => $row->rca_name, 'levels' => [], 'site_types' => []];
    //             }
    //             if ($row->person_level) {
    //                 $lvl = (int) ltrim(strtoupper($row->person_level), 'L');
    //                 if ($lvl >= 1 && $lvl <= 11) {
    //                     $tts[$tt]['levels'][] = $lvl;
    //                     // Track site type for this TT
    //                     $site = ($row->site_type === 'HUB') ? 'HUB' : 'STRATEGIC';
    //                     $tts[$tt]['site_types'][$lvl][] = $site;
    //                 }
    //             }
    //         }

    //         // Initialize report data
    //         $reportData = [];
    //         foreach ($validRca as $alarm) {
    //             for ($i = 1; $i <= 11; $i++) {
    //                 $reportData[$alarm]["L{$i}_HUB_YES"] = 0;
    //                 $reportData[$alarm]["L{$i}_STRATEGIC_YES"] = 0;
    //                 $reportData[$alarm]["L{$i}_TOTAL_YES"] = 0;

    //                 $reportData[$alarm]["L{$i}_HUB_NO"] = 0;
    //                 $reportData[$alarm]["L{$i}_STRATEGIC_NO"] = 0;
    //                 $reportData[$alarm]["L{$i}_TOTAL_NO"] = 0;
    //             }
    //             $reportData[$alarm]['total'] = 0;
    //         }

    //         // Fill report data with YES/NO counts by site type
    //         foreach ($tts as $tt) {
    //             $alarm = $tt['rca_name'];
    //             $reportData[$alarm]['total']++;

    //             for ($i = 1; $i <= 11; $i++) {
    //                 $siteArray = isset($tt['site_types'][$i]) ? $tt['site_types'][$i] : [];

    //                 // YES counts
    //                 $hubYes = in_array('HUB', $siteArray) ? 1 : 0;
    //                 $strategicYes = in_array('STRATEGIC', $siteArray) ? 1 : 0;
    //                 $totalYes = $hubYes + $strategicYes;

    //                 $reportData[$alarm]["L{$i}_HUB_YES"] += $hubYes;
    //                 $reportData[$alarm]["L{$i}_STRATEGIC_YES"] += $strategicYes;
    //                 $reportData[$alarm]["L{$i}_TOTAL_YES"] += $totalYes;

    //                 // NO counts
    //                 $blockedRcaHub = [
    //                     'RCA: AC_FAIL',
    //                     'RCA: DG_FAIL_TO_START',
    //                     'RCA: RECTIFIER_FAIL'
    //                 ];

    //                 if ($totalYes == 0) {

    //                     // 🚫 HUB NO should NOT increase for these 3 RCA
    //                     if (!in_array($alarm, $blockedRcaHub)) {
    //                         $reportData[$alarm]["L{$i}_HUB_NO"]++;
    //                     }

    //                     // ✔ ALWAYS count Strategic NO
    //                     $reportData[$alarm]["L{$i}_STRATEGIC_NO"]++;

    //                     // ✔ TOTAL_NO = HUB_NO + Strategic NO
    //                     $reportData[$alarm]["L{$i}_TOTAL_NO"]++;
    //                 }
    //             }
    //         }

    //         // Calculate grand totals
    //         $grandTotals = [];
    //         for ($i = 1; $i <= 11; $i++) {
    //             $grandTotals["L{$i}_HUB_YES"] = 0;
    //             $grandTotals["L{$i}_STRATEGIC_YES"] = 0;
    //             $grandTotals["L{$i}_TOTAL_YES"] = 0;

    //             $grandTotals["L{$i}_HUB_NO"] = 0;
    //             $grandTotals["L{$i}_STRATEGIC_NO"] = 0;
    //             $grandTotals["L{$i}_TOTAL_NO"] = 0;
    //         }
    //         $grandTotals['total'] = 0;

    //         foreach ($validRca as $alarm) {
    //             for ($i = 1; $i <= 11; $i++) {
    //                 $grandTotals["L{$i}_HUB_YES"] += $reportData[$alarm]["L{$i}_HUB_YES"];
    //                 $grandTotals["L{$i}_STRATEGIC_YES"] += $reportData[$alarm]["L{$i}_STRATEGIC_YES"];
    //                 $grandTotals["L{$i}_TOTAL_YES"] += $reportData[$alarm]["L{$i}_TOTAL_YES"];

    //                 $grandTotals["L{$i}_HUB_NO"] += $reportData[$alarm]["L{$i}_HUB_NO"];
    //                 $grandTotals["L{$i}_STRATEGIC_NO"] += $reportData[$alarm]["L{$i}_STRATEGIC_NO"];
    //                 $grandTotals["L{$i}_TOTAL_NO"] += $reportData[$alarm]["L{$i}_TOTAL_NO"];
    //             }
    //             $grandTotals['total'] += $reportData[$alarm]['total'];
    //         }

    //         // Build table
    //         $mail_content_2 = '
    //         <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;margin-top:25px;">
    //             TT Count by Call Initiation Status (L1 &ndash; L11)
    //         </h3>
    //         <table border="1" cellpadding="5" cellspacing="0" width="100%" style="font-size:10px;">
    //         <tr style="background:#17A2B8;color:#fff;">
    //             <th rowspan="2">Alarm</th>';

    //         for ($i = 1; $i <= 11; $i++) {
    //             $mail_content_2 .= '<th colspan="6">L' . $i . '</th>';
    //         }
    //         $mail_content_2 .= '<th rowspan="2">Total</th></tr><tr style="background:#17A2B8;color:#fff;">';

    //         for ($i = 1; $i <= 11; $i++) {
    //             $mail_content_2 .= '<th>H-NO</th><th>H-YES</th>';
    //             $mail_content_2 .= '<th>S-NO</th><th>S-YES</th>';
    //             $mail_content_2 .= '<th>T-NO</th><th>T-YES</th>';
    //         }
    //         $mail_content_2 .= '</tr>';

    //         // Fill rows
    //         foreach ($validRca as $alarm) {
    //             $mail_content_2 .= '<tr><td>' . $alarm . '</td>';
    //             for ($i = 1; $i <= 11; $i++) {
    //                 $mail_content_2 .= '<td>' . $reportData[$alarm]["L{$i}_HUB_NO"] . '</td>';
    //                 $mail_content_2 .= '<td>' . $reportData[$alarm]["L{$i}_HUB_YES"] . '</td>';
    //                 $mail_content_2 .= '<td>' . $reportData[$alarm]["L{$i}_STRATEGIC_NO"] . '</td>';
    //                 $mail_content_2 .= '<td>' . $reportData[$alarm]["L{$i}_STRATEGIC_YES"] . '</td>';
    //                 $mail_content_2 .= '<td>' . $reportData[$alarm]["L{$i}_TOTAL_NO"] . '</td>';
    //                 $mail_content_2 .= '<td>' . $reportData[$alarm]["L{$i}_TOTAL_YES"] . '</td>';
    //             }
    //             $mail_content_2 .= '<td>' . $reportData[$alarm]['total'] . '</td></tr>';
    //         }

    //         // Grand total row
    //         $mail_content_2 .= '<tr style="font-weight:bold;background:#17A2B8;color:#fff;"><td>Grand Total</td>';
    //         for ($i = 1; $i <= 11; $i++) {
    //             $mail_content_2 .= '<td>' . $grandTotals["L{$i}_HUB_NO"] . '</td>';
    //             $mail_content_2 .= '<td>' . $grandTotals["L{$i}_HUB_YES"] . '</td>';
    //             $mail_content_2 .= '<td>' . $grandTotals["L{$i}_STRATEGIC_NO"] . '</td>';
    //             $mail_content_2 .= '<td>' . $grandTotals["L{$i}_STRATEGIC_YES"] . '</td>';
    //             $mail_content_2 .= '<td>' . $grandTotals["L{$i}_TOTAL_NO"] . '</td>';
    //             $mail_content_2 .= '<td>' . $grandTotals["L{$i}_TOTAL_YES"] . '</td>';
    //         }
    //         $mail_content_2 .= '<td>' . $grandTotals['total'] . '</td></tr>';

    //         $mail_content_2 .= '</table>';


    //         /* =====================================================
    //         * FINAL MAIL
    //         * ===================================================== */

    //         $final_mail = "
    //         <html><body style='font-family:Arial'>
    //             $mail_content_1<br><br>
    //             $mail_content_3<br><br>
    //             $mail_content_4<br><br>
    //             $mail_content_5<br><br>


    //             $mail_content_2<br><br>  

    //             Regards,<br>CloudCatch MTX SmartDesk Team<br>
    //             <small>System generated mail</small>
    //         </body></html>";

    //         $attachments = 'daily_tt_csv_report.csv';
    //         $to = "pratyush.srivastava@vodafoneidea.com";

    //         CustomHelpers::sendMailWithFileAttachDailyAutoMail(
    //             "ankit.singh@cloudcatch.co",      // TO
    //             "ankit.singh@cloudcatch.co",   // CC
    //             "Daily BSS Report Summary - $reportDate",
    //             $final_mail,
    //             $attachments
    //         );


    //         echo $final_mail;
    //     } catch (\Throwable $th) {
    //         \Log::error('Daily TT Combined Report Error', [
    //             'message' => $th->getMessage(),
    //             'line' => $th->getLine(),
    //         ]);
    //     }
    // }

    // public function generateSlaCsvNSAForDate()
    // {
    //     // Get all child alarm IDs to exclude
    //     $yesterdayDate = Carbon::yesterday(); // actual date
    //     $date = $yesterdayDate->format('Y-m-d'); // for query
    //     $alarmIds = ChildAlarms::pluck('ALARM_ID');


    //     $data = MTX_Alarm::select(
    //         'mtx_tbl_nds_alarm.id',
    //         'mtx_tbl_nds_alarm.MTX_HPSM_TT',
    //         'mtx_tbl_nds_alarm.CATEGORY',
    //         'mtx_tbl_nds_alarm.MTX_NSSID',
    //         'mtx_tbl_nds_alarm.MTX_NODE_NAME',
    //         'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
    //         'mtx_tbl_nds_alarm.rca_name',
    //         DB::raw('mtx_tbl_nds_alarm.created_at as alarm_created_at'),
    //         'mtx_tbl_nds_alarm.MTX_ALARM_END_DATE',
    //         'mtx_tbl_nds_alarm.MTX_ALARM_START_DATE',
    //         'mtx_tbl_nds_alarm.MTX_HPSM_TT_CREATION_DATE',
    //         'mtx_tbl_nds_alarm.IP_VENDOR',
    //         'mtx_tbl_nds_alarm.RCA',
    //         'tbl_esclation_matrix.SITE_TYPE',
    //         'tbl_esclation_matrix.Site_Name',
    //         'mtx_tbl_nds_alarm.MTX_MTTR',
    //         'mtx_tbl_nds_alarm.ClosedTime'
    //     )
    //         ->with(['callHistory.user'])
    //         ->leftJoin('tbl_esclation_matrix', 'mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
    //         ->whereNotIn('mtx_tbl_nds_alarm.id', $alarmIds)
    //         ->whereIn('mtx_tbl_nds_alarm.Domain', ['MTX', 'NSS'])
    //         ->whereDate('mtx_tbl_nds_alarm.CREATED_AT', $date)

    //         // 🔥 HUB → exclude 3 RCA logic
    //         ->where(function ($q) {
    //             $blocked = [
    //                 'RCA: AC_FAIL',
    //                 'RCA: DG_FAIL_TO_START',
    //                 'RCA: RECTIFIER_FAIL'
    //             ];

    //             $q->where('tbl_esclation_matrix.SITE_TYPE', '!=', 'HUB')
    //                 ->orWhereNotIn('mtx_tbl_nds_alarm.RCA', $blocked);
    //         })

    //         ->get();


    //     $csvFileName = "daily_tt_csv_report.csv";

    //     $csvDirectory = public_path('csvAttech');

    //     // Check if the directory exists, create it if not
    //     if (!is_dir($csvDirectory)) {
    //         mkdir($csvDirectory, 0755, true); // Create the directory if it doesn't exist
    //     }

    //     echo '<br> ===> csvFileNameq ==> ' . $csvFileName;

    //     $csvFilePath = $csvDirectory . DIRECTORY_SEPARATOR . $csvFileName;

    //     // Open CSV file
    //     $file = fopen($csvFilePath, 'w');

    //     // CSV header
    //     fputcsv($file, [
    //         'Category',
    //         'HPSM TT',
    //         'Circle',
    //         'Node',
    //         'NSSID',
    //         'RCA',
    //         'Site Type',
    //         'Site Name',
    //         'IP Vendor',
    //         'SD Start',
    //         'HPSM TT Start',
    //         'CC Create',
    //         'DT End',
    //         'SD Close',
    //         'SLA Status',
    //         'MTR'
    //     ]);

    //     // Write rows
    //     foreach ($data as $row) {
    //         $slaStatus = 'Out of SLA';

    //         if ($row->callHistory->count()) {
    //             $createdAt = Carbon::parse($row->alarm_created_at);
    //             $requiredLevels = in_array($row->SITE_TYPE, ['STRATEGIC', 'MTX']) ? range(1, 11) : range(1, 5);

    //             $validLevels = $row->callHistory
    //                 ->filter(fn($c) => $c->call_duration > 0 && Carbon::parse($c->created_at)->diffInMinutes($createdAt) <= 20)
    //                 ->pluck('person_level')
    //                 ->map(fn($l) => (int) filter_var($l, FILTER_SANITIZE_NUMBER_INT))
    //                 ->unique()
    //                 ->toArray();

    //             if (empty(array_diff($requiredLevels, $validLevels))) {
    //                 $slaStatus = 'Within SLA';
    //             }
    //         }

    //         $mtrMin = Carbon::parse($row->alarm_created_at)
    //             ->diffInMinutes(Carbon::parse($row->ClosedTime));

    //         fputcsv($file, [
    //             $row->CATEGORY,
    //             $row->MTX_HPSM_TT,
    //             $row->MTX_SPAN_CIR_NAME,
    //             $row->MTX_NODE_NAME,
    //             $row->MTX_NSSID,
    //             $row->rca_name,
    //             $row->SITE_TYPE,
    //             $row->Site_Name,
    //             $row->IP_VENDOR,
    //             optional($row->MTX_ALARM_START_DATE)->format('d-M H:i'),
    //             optional($row->MTX_HPSM_TT_CREATION_DATE)->format('d-M H:i'),
    //             Carbon::parse($row->alarm_created_at)->format('d-M H:i'),
    //             optional($row->MTX_ALARM_END_DATE)->format('d-M H:i'),
    //             optional($row->ClosedTime)->format('d-M H:i'),
    //             $slaStatus,
    //             sprintf('%02dh %02dm', intdiv($mtrMin, 60), $mtrMin % 60)
    //         ]);
    //     }

    //     fclose($file);

    //     return $csvFilePath;
    // }

    public function dailyCircleBssFirenAndSmokeReport()
    {

        try {

            $reportDate = \Carbon\Carbon::yesterday()->toDateString();
            //$reportDate = '2026-05-15';
            $sheet1Data = $this->getCircleDailyDetailsFireAndSmoke($reportDate);
            $sheet2Data = $this->getCircleMonthlyDetailsFireAndSmoke($reportDate);

            $alarmIds = ChildAlarms::pluck('ALARM_ID');

            // 🔹 Daily Report
            $fireSmokeReport = DB::table('mtx_tbl_nds_alarm as a')
                ->leftJoin('tbl_esclation_matrix as em', function ($join) {
                    $join->on('a.MTX_NSSID', '=', 'em.NSS_ID')
                        ->where('a.CATEGORY', '=', 'BSS');
                })
                ->select(
                    'a.MTX_SPAN_CIR_NAME as circle',
                    DB::raw('COUNT(*) as total_count'),
                    DB::raw('GROUP_CONCAT(DISTINCT a.MTX_NSSID ORDER BY a.MTX_NSSID SEPARATOR ", ") as nss_ids')
                )
                ->whereDate('a.CREATED_AT', $reportDate)
                ->where('a.Domain', 'BSS')
                ->where('a.CATEGORY', 'BSS')
                //->whereRaw("TRIM(a.rca_name) = 'RCA: FIRE_AND_SMOKE'")
                ->where(function ($q) {
                    $q->whereRaw("TRIM(a.rca_name) = 'RCA: FIRE_AND_SMOKE'")
                        ->orWhereRaw("TRIM(a.rca_name) = 'RCA :FireSmoke'");
                })
                ->whereNotIn('a.id', $alarmIds)
                ->whereNotNull('em.NSS_ID')
                ->where(function ($q) {
                    $q->whereNull('em.SITE_TYPE')
                        ->orWhere('em.SITE_TYPE', '!=', 'HUB');
                })
                ->groupBy('a.MTX_SPAN_CIR_NAME')
                ->orderBy('a.MTX_SPAN_CIR_NAME')
                ->get();


            // 🔹 HTML circle wise count map
            $circleWiseCount = [];
            foreach ($fireSmokeReport as $row) {
                $circleWiseCount[$row->circle] = $row->total_count;
            }


            // 🔹 Monthly Report
            $startOfMonth = \Carbon\Carbon::now()->startOfMonth()->toDateString();
            $endOfMonth   = \Carbon\Carbon::now()->endOfMonth()->toDateString();

            $monthlyReport = DB::table('mtx_tbl_nds_alarm as a')
                ->leftJoin('tbl_esclation_matrix as em', function ($join) {
                    $join->on('a.MTX_NSSID', '=', 'em.NSS_ID')
                        ->where('a.CATEGORY', '=', 'BSS');
                })
                ->select(
                    'a.MTX_SPAN_CIR_NAME as circle',
                    DB::raw('COUNT(*) as total_count'),
                    DB::raw('GROUP_CONCAT(DISTINCT a.MTX_NSSID ORDER BY a.MTX_NSSID SEPARATOR ", ") as nss_ids')
                )
                ->whereBetween(
                    'a.CREATED_AT',
                    [$startOfMonth, $endOfMonth]
                )
                ->where('a.Domain', 'BSS')
                ->where('a.CATEGORY', 'BSS')
                //->whereRaw("TRIM(a.rca_name) = 'RCA: FIRE_AND_SMOKE'")
                ->where(function ($q) {
                    $q->whereRaw("TRIM(a.rca_name) = 'RCA: FIRE_AND_SMOKE'")
                        ->orWhereRaw("TRIM(a.rca_name) = 'RCA :FireSmoke'");
                })
                ->whereNotIn('a.id', $alarmIds)
                ->whereNotNull('em.NSS_ID')
                ->where(function ($q) {
                    $q->whereNull('em.SITE_TYPE')
                        ->orWhere('em.SITE_TYPE', '!=', 'HUB');
                })
                ->groupBy('a.MTX_SPAN_CIR_NAME')
                ->orderBy('a.MTX_SPAN_CIR_NAME')
                ->get();

            // 🔹 Build HTML
            $mail_content_fire = '
        <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;">
            FIRE &amp; SMOKE – Circle Wise Summary (BSS)<br>
            <small>Date : ' . $reportDate . '</small>
        </h3>
        <table border="1" cellpadding="6" cellspacing="0" width="100%" style="font-size:11px;border-collapse:collapse;">
        <tr style="background:#17A2B8;color:#fff;">
            <th>Circle</th>
            <th>Total Count</th>
            <th>NSS ID(s)</th>
        </tr>';

            $grandTotal = 0;
            foreach ($fireSmokeReport as $row) {
                $mail_content_fire .= "
            <tr>
                <td>{$row->circle}</td>
                <td style='text-align:center;'>{$row->total_count}</td>
                <td>{$row->nss_ids}</td>
            </tr>";
                $grandTotal += $row->total_count;
            }

            $mail_content_fire .= "
        <tr style='font-weight:bold;background:#17A2B8;color:#fff;'>
            <td>Grand Total</td>
            <td style='text-align:center;'>{$grandTotal}</td>
            <td>-</td>
        </tr>
        </table>";

            // 🔹 Generate Excel/CSV with 2 sheets
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
            $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
            xmlns:o="urn:schemas-microsoft-com:office:office"
            xmlns:x="urn:schemas-microsoft-com:office:excel"
            xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";

            // --- Sheet 1: Daily ---
            // ---------- SHEET 1 : D-1 (FULL CSV COLUMNS) ----------
            $xml .= '<Worksheet ss:Name="D-1"><Table>';

            // 🔹 Header row 
            $xml .= '<Row>';
            foreach ($sheet1Data['columns'] as $col) {
                $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($col) . '</Data></Cell>';
            }
            $xml .= '</Row>';

            // 🔹 Data rows
            foreach ($sheet1Data['rows'] as $row) {
                $xml .= '<Row>';
                foreach ($sheet1Data['columns'] as $col) {
                    $val = $row[$col] ?? '';
                    $type = is_numeric($val) ? 'Number' : 'String';
                    $xml .= '<Cell><Data ss:Type="' . $type . '">' . htmlspecialchars($val) . '</Data></Cell>';
                }
                $xml .= '</Row>';
            }


            $xml .= '</Table></Worksheet>';



            // --- Sheet 2: Monthly ---

            $xml .= '<Worksheet ss:Name="Whole Month"><Table>';

            // 🔹 Header row 
            $xml .= '<Row>';
            foreach ($sheet2Data['columns'] as $col) {
                $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($col) . '</Data></Cell>';
            }
            $xml .= '</Row>';

            // 🔹 Data rows
            foreach ($sheet2Data['rows'] as $row) {
                $xml .= '<Row>';
                foreach ($sheet2Data['columns'] as $col) {
                    $val = $row[$col] ?? '';
                    $type = is_numeric($val) ? 'Number' : 'String';
                    $xml .= '<Cell><Data ss:Type="' . $type . '">' . htmlspecialchars($val) . '</Data></Cell>';
                }
                $xml .= '</Row>';
            }


            $xml .= '</Table></Worksheet>';



            $xml .= '</Workbook>';

            $directory = public_path('csvAttech');

            // $fileName = 'Circle' . $circle . 'DailyReport' . date('YmdHis') . '.xls';
            $fileName = 'daily_monthly_fire_smoke.xls';

            $filePath = $directory . DIRECTORY_SEPARATOR . $fileName;

            // Add UTF-8 BOM for Excel compatibility
            $xmlWithBom = "\xEF\xBB\xBF" . $xml;
            //dd($filePath, $xmlWithBom);
            // ✅ Save fresh file before mail
            file_put_contents($filePath, $xmlWithBom);

            // ✅ ENSURE FILE IS FULLY WRITTEN BEFORE MAIL
            clearstatcache();
            usleep(500000); // 0.5 second wait

            if (!file_exists($filePath) || filesize($filePath) === 0) {
                throw new \Exception("CSV file not ready: " . $filePath);
            }
            // 🔹 Final Mail Body
            $final_mail = "
        <html>
        <body style='font-family:Arial'>
            $mail_content_fire
            <br><br>
            Regards,<br>
            CloudCatch MTX SmartDesk Team<br>
            <small>System generated mail</small>
        </body>
        </html>";
            $to =      "deep.patel2@vodafoneidea.com,sanjib.de@vodafoneidea.com,kandhan.m@vodafoneidea.com,setu.das@vodafoneidea.com,
                        rahul.tupare@vodafoneidea.com,kiran.shaik@vodafoneidea.com,rohit.jangid1@vodafoneidea.com,satyam.chaudhary@vodafoneidea.com,
                        atul.arote@vodafoneidea.com,sandipan.biswas2@vodafoneidea.com,sandeep.singh3@vodafoneidea.com,
                        anjil.kumar@vodafoneidea.com,harkirat.singh@vodafoneidea.com,kuntal.ganguly@vodafoneidea.com,
                        shashank.upadhyay@vodafoneidea.com,arun.r@vodafoneidea.com,janipalli.sudheer@vodafoneidea.com,
                        vipul.wadhwa2@vodafoneidea.com,sumit.bajpai@vodafoneidea.com
                        kiran.matnani@vodafoneidea.com,kamaraj.s@vodafoneidea.com,Venugopal.VR@vodafoneidea.com,srikumar.ghosh@vodafoneidea.com,
                        satyendrakumar.tripathi@vodafoneidea.com,fazlur.rahman@vodafoneidea.com,Deepak.Bade@vodafoneidea.com,
                        jithin.joseph@vodafoneidea.com,ghanshyam.kumar2@vodafoneidea.com,vishal.verma@vodafoneidea.com,
                        vinodkumar.gautam1@vodafoneidea.com,debasis.mohapatra@vodafoneidea.com,anupam.gaur1@vodafoneidea.com,
                        simranjot.singh@vodafoneidea.com,sumeet.bansal@vodafoneidea.com,subhasis.roy@vodafoneidea.com,
                        daize.raj7@vodafoneidea.com,pradeep.medukonduru@vodafoneidea.com,chirag.wadhwa@vodafoneidea.com,amod.hooda1@vodafoneidea.com,
                        SATYANARAYANA.MURTHY@vodafoneidea.com,sudhindra.j@vodafoneidea.com,amit.sharma3@vodafoneidea.com,ravi.rai@vodafoneidea.com,
                        ashish.neolia@vodafoneidea.com,basharat.shafie1@vodafoneidea.com,ganesh.sahu@vodafoneidea.com,ravi.singh@vodafoneidea.com,
                        roshan.singh2@vodafoneidea.com,karminder.dhaliwal@vodafoneidea.com,abhay.singh@vodafoneidea.com,manish.paliwal@vodafoneidea.com,
                        dhileep.mathew@vodafoneidea.com,venkata.dintakurthi@vodafoneidea.com,Rajesh.Wadhera@vodafoneidea.com,gaurav.kumar3@vodafoneidea.com,
                        pratyush.srivastava@vodafoneidea.com,nitin.singhp@vodafoneidea.com,roshan.gawade@cloudcatch.co,pulin.mishra@cloudcatch.co,pranoti.bhore@cloudcatch.co";

            $to =  "sneharajgure11@gmail.com,roshan.gawade@cloudcatch.co,pranoti.bhore@cloudcatch.co";
            $cc =      "ankit.singh@cloudcatch.co,sneharajgure11@gmail.com";




            $subject = "Fire And Smoke All Circle Report D-1";

            $mail_content = $final_mail;

            echo $final_mail;


            $csvDirectory = public_path('csvAttech');
            $csvFileName1 = 'daily_monthly_fire_smoke.xls';

            $csvFilePath1 = $csvDirectory . DIRECTORY_SEPARATOR . $csvFileName1;

            // Wait for files to be fully written and closed
            sleep(2);

            // Copy CSV files to remote server using SCP
            $remoteServer = 'l2unix@10.19.71.156';
            $remotePath = '/home/l2unix/cloudcatchmail/files';
            $sshKey = '/var/www/html/id_rsa';
            $sshConfig = '/var/www/html/ssh_config';

            // Ensure files exist and have content before copying
            $logFile = "/var/www/html/sshdebug.log";
            $filesReady = false;
            $maxRetries = 5;
            $retryCount = 0;

            // Retry logic to ensure files are fully written
            while ($retryCount < $maxRetries && !$filesReady) {
                if (file_exists($csvFilePath1)) {
                    $file1Size = filesize($csvFilePath1);

                    // Check if files have content (at least header row)
                    if ($file1Size > 0) {
                        $filesReady = true;
                    } else {
                        $retryCount++;
                        sleep(1);
                    }
                } else {
                    $retryCount++;
                    sleep(1);
                }
            }

            if ($filesReady) {
                // Create a known_hosts file in a writable location
                $knownHostsFile = '/tmp/known_hosts_' . get_current_user();
                if (!file_exists($knownHostsFile)) {
                    touch($knownHostsFile);
                    chmod($knownHostsFile, 0600);
                }

                // Copy first CSV file with proper SSH options
                $scpCommand1 = "scp -i $sshKey -F $sshConfig -o StrictHostKeyChecking=no -o UserKnownHostsFile=" . escapeshellarg($knownHostsFile) . " " . escapeshellarg($csvFilePath1) . " $remoteServer:$remotePath/ 2>&1";
                $scpOutput1 = shell_exec($scpCommand1);


                file_put_contents($logFile, date('Y-m-d H:i:s') . " - SCP Copy 1: $scpCommand1\nOutput: $scpOutput1\n", FILE_APPEND);

                sleep(1);
            } else {
                // Log error if files don't exist or are empty
                $errorMsg = date('Y-m-d H:i:s') . " - ERROR: CSV files not ready after $maxRetries retries!\n";
                $errorMsg .= "File 1 exists: " . (file_exists($csvFilePath1) ? 'YES' : 'NO') . " - $csvFilePath1\n";
                $errorMsg .= "File 1 size: " . (file_exists($csvFilePath1) ? filesize($csvFilePath1) : 'N/A') . " bytes\n";

                file_put_contents($logFile, $errorMsg, FILE_APPEND);
            }

            // Send email with both CSV attachments 
            $attachments = 'daily_monthly_fire_smoke.xls';
            $response = CustomHelpers::sendMailWithFileAttachDailyAutoMail($to, $cc, $subject, $mail_content, $attachments);
        } catch (\Throwable $th) {
            \Log::error('Fire And Smoke All Circle Report Error', [
                'message' => $th->getMessage(),
                'line' => $th->getLine(),
            ]);
        }
    }


    // ************************ Day-1 circle data Start ************************ 
    public function getCircleDailyDetailsFireAndSmoke($reportDate)
    {
        set_time_limit(0);

        $alarmIds = ChildAlarms::pluck('ALARM_ID');



        $query = MTX_Alarm::select(
            'mtx_tbl_nds_alarm.id',
            'mtx_tbl_nds_alarm.MTX_HPSM_TT',
            'mtx_tbl_nds_alarm.CATEGORY',
            'mtx_tbl_nds_alarm.MTX_NSSID',
            'mtx_tbl_nds_alarm.MTX_NODE_NAME',
            'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
            'mtx_tbl_nds_alarm.rca_name',
            DB::raw('mtx_tbl_nds_alarm.created_at as alarm_created_at'),
            'mtx_tbl_nds_alarm.UPDATED_TIME',
            'mtx_tbl_nds_alarm.MTX_ALARM_END_DATE',
            'mtx_tbl_nds_alarm.MTX_ALARM_START_DATE',
            'mtx_tbl_nds_alarm.MTX_HPSM_TT_CREATION_DATE',
            'mtx_tbl_nds_alarm.IS_BUNCH_TT',
            'mtx_tbl_nds_alarm.IP_VENDOR',
            'mtx_tbl_nds_alarm.RCA',
            'tbl_esclation_matrix.SITE_TYPE',
            'tbl_esclation_matrix.Site_Name',
            'mtx_tbl_nds_alarm.MTX_MTTR',
            'mtx_tbl_nds_alarm.ClosedTime'
        )
            ->with([
                'callHistory' => function ($q) {
                    $q->select(
                        'call_history_id',
                        'HPSM_TT',
                        'SDTT_ID',
                        'USER_ID',
                        'person_level',
                        'just_spoke_reason',
                        'just_spoke_level',
                        'call_id',
                        'call_duration',
                        'created_at'
                    )->orderBy('created_at', 'asc');
                },
                'callHistory.user' => function ($q) {
                    $q->select('USER_ID', 'FULL_NAME');
                }
            ])
            ->leftJoin('tbl_esclation_matrix', function ($join) {
                $join->on('mtx_tbl_nds_alarm.MTX_NODE_NAME', '=', 'tbl_esclation_matrix.NODE_NAME')
                    ->where('mtx_tbl_nds_alarm.CATEGORY', '=', 'NSS')
                    ->orOn('mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
                    ->where('mtx_tbl_nds_alarm.CATEGORY', '=', 'BSS');
            })
            ->whereNotIn('mtx_tbl_nds_alarm.id', $alarmIds)

            // ✅ Only BSS
            ->where('mtx_tbl_nds_alarm.Domain', 'BSS')

            // ✅ Only FIRE AND SMOKE
            //->whereRaw("TRIM(mtx_tbl_nds_alarm.rca_name) = 'RCA: FIRE_AND_SMOKE'")
            ->where(function ($q) {
                $q->whereRaw("TRIM(mtx_tbl_nds_alarm.rca_name) = 'RCA: FIRE_AND_SMOKE'")
                    ->orWhereRaw("TRIM(mtx_tbl_nds_alarm.rca_name) = 'RCA :FireSmoke'");
            })

            // ✅ REMOVE MTX Site Type
            // ->where(function ($q) {
            //     $q->whereNotNull('tbl_esclation_matrix.SITE_TYPE')
            //         ->where('tbl_esclation_matrix.SITE_TYPE', '!=', 'MTX');
            // })
            ->where(function ($q) {
                $q->whereNotNull('tbl_esclation_matrix.SITE_TYPE')
                    ->whereNotIn('tbl_esclation_matrix.SITE_TYPE', ['MTX', 'HUB']);
            })

            // ✅ Monthly filter
            ->whereDate('mtx_tbl_nds_alarm.CREATED_AT', $reportDate);


        $data = $query->get();

        $rows = [];

        foreach ($data as $value) {

            $callHistory = $value->callHistory;
            $totalCallCount = $callHistory->count();

            $userName = $lastCallTime = $justSpokeLevel = $justSpokeReason = '-';
            $slaStatus = 'Out of SLA';

            $alarmCreated = $value->alarm_created_at ? \Carbon\Carbon::parse($value->alarm_created_at) : null;
            $dtStart      = $value->MTX_ALARM_START_DATE ? \Carbon\Carbon::parse($value->MTX_ALARM_START_DATE) : null;
            $dtEnd        = $value->MTX_ALARM_END_DATE ? \Carbon\Carbon::parse($value->MTX_ALARM_END_DATE) : null;
            $hpsmStart    = $value->MTX_HPSM_TT_CREATION_DATE ? \Carbon\Carbon::parse($value->MTX_HPSM_TT_CREATION_DATE) : null;
            $sdClose      = ($value->ClosedTime && $value->ClosedTime != '0000-00-00 00:00:00')
                ? \Carbon\Carbon::parse($value->ClosedTime)
                : null;

            $persons = array_fill(1, 11, '-');
            $validLevels = [];
            $attemptCount = 0;

            foreach ($callHistory as $call) {

                if ($call->call_id && $call->call_duration > 0) {
                    $attemptCount++;

                    if (
                        $alarmCreated &&
                        \Carbon\Carbon::parse($call->created_at)->diffInMinutes($alarmCreated) <= 20
                    ) {
                        if (preg_match('/L(\d+)/', $call->person_level, $m)) {
                            $validLevels[(int)$m[1]] = true;
                        }
                    }
                }

                if (preg_match('/L(\d+)/', $call->person_level, $m)) {
                    $lvl = (int)$m[1];
                    if ($lvl >= 1 && $lvl <= 11) {
                        $persons[$lvl] = 'Yes';
                    }
                }
            }

            if ($totalCallCount > 0) {
                $firstCall = $callHistory->first();
                $lastCall  = $callHistory->last();

                $lastCallTime    = optional($lastCall)->created_at ?? '-';
                $justSpokeLevel  = $firstCall->just_spoke_level ?? '-';
                $justSpokeReason = $firstCall->just_spoke_reason ?? '-';
                $userName        = optional($firstCall->user)->FULL_NAME ?? '-';

                $requiredLevels = in_array($value->SITE_TYPE, ['MTX', 'STRATEGIC'])
                    ? range(1, 11)
                    : range(1, 5);

                $slaStatus = empty(array_diff($requiredLevels, array_keys($validLevels)))
                    ? 'Within SLA'
                    : 'Out of SLA';
            }

            // $durationDT = ($dtStart && $dtEnd)
            //     ? $dtStart->diff($dtEnd)->format('%hh %im %ss')
            //     : '-';

            // $durationSD = ($alarmCreated && $sdClose)
            //     ? $alarmCreated->diff($sdClose)->format('%hh %im %ss')
            //     : '-';

            // $durationTT = ($dtStart && $hpsmStart)
            //     ? $dtStart->diff($hpsmStart)->format('%hh %im %ss')
            //     : '-';

            //count shows in min
            $durationDT = ($dtStart && $dtEnd)
                ? $dtStart->diffInMinutes($dtEnd)
                : '-';

            $durationSD = ($alarmCreated && $sdClose)
                ? $alarmCreated->diffInMinutes($sdClose)
                : '-';


            $durationTT = ($dtStart && $hpsmStart)
                ? $dtStart->diffInMinutes($hpsmStart)
                : '-';

            $MTR = ($alarmCreated && $sdClose)
                ? gmdate('H\h i\m', $sdClose->diffInSeconds($alarmCreated))
                : '-';

            $rows[] = [
                'Category' => $value->CATEGORY,
                'HPSM_TT' => $value->MTX_HPSM_TT,
                'Circle' => $value->MTX_SPAN_CIR_NAME,
                'Node Name' => $value->MTX_NODE_NAME,
                'NSSID' => $value->MTX_NSSID,
                'RCA Name' => $value->rca_name,
                'Site Type' => $value->SITE_TYPE,
                'Site Name' => $value->Site_Name,
                'IP Vendor' => $value->IP_VENDOR,
                'RCS SMS' => $value->RCA,
                'Alarm Start Time' => optional($dtStart)->format('d-M H:i'),
                'HPSMTT TT Start Time' => optional($hpsmStart)->format('d-M H:i'),
                'SD Creation Time' => optional($alarmCreated)->format('d-M H:i'),
                'Alarm End Time' => optional($dtEnd)->format('d-M H:i'),
                'SD Closure Time' => optional($sdClose)->format('d-M H:i'),
                'Duration ( SD Creation Time - SD Closure Time)' => $durationDT,
                'Duration ( DT End time - DT Start Time)' => $durationSD,
                'Duration ( DT Start Time - HPSM TT Start Time)' => $durationTT,
                'SLA Status' => $slaStatus,
                'CC MTR' => $MTR,
                'HPSM MTR' => $value->MTX_MTTR

            ];
        }

        return [
            'columns' => array_keys($rows[0] ?? []),
            'rows' => $rows
        ];
    }

    // ************************ Day-1 circle data End ************************ 

    // ************************ Monthly circle data Start ************************ 
    public function getCircleMonthlyDetailsFireAndSmoke($reportDate)
    {
        set_time_limit(0);

        $alarmIds = ChildAlarms::pluck('ALARM_ID');

        $startOfMonth = \Carbon\Carbon::parse($reportDate)->startOfMonth()->toDateString();
        $endOfMonth   = \Carbon\Carbon::parse($reportDate)->endOfMonth()->toDateString();

        $query = MTX_Alarm::select(
            'mtx_tbl_nds_alarm.id',
            'mtx_tbl_nds_alarm.MTX_HPSM_TT',
            'mtx_tbl_nds_alarm.CATEGORY',
            'mtx_tbl_nds_alarm.MTX_NSSID',
            'mtx_tbl_nds_alarm.MTX_NODE_NAME',
            'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
            'mtx_tbl_nds_alarm.rca_name',
            DB::raw('mtx_tbl_nds_alarm.created_at as alarm_created_at'),
            'mtx_tbl_nds_alarm.UPDATED_TIME',
            'mtx_tbl_nds_alarm.MTX_ALARM_END_DATE',
            'mtx_tbl_nds_alarm.MTX_ALARM_START_DATE',
            'mtx_tbl_nds_alarm.MTX_HPSM_TT_CREATION_DATE',
            'mtx_tbl_nds_alarm.IS_BUNCH_TT',
            'mtx_tbl_nds_alarm.IP_VENDOR',
            'mtx_tbl_nds_alarm.RCA',
            'tbl_esclation_matrix.SITE_TYPE',
            'tbl_esclation_matrix.Site_Name',
            'mtx_tbl_nds_alarm.MTX_MTTR',
            'mtx_tbl_nds_alarm.ClosedTime'
        )
            ->with([
                'callHistory' => function ($q) {
                    $q->select(
                        'call_history_id',
                        'HPSM_TT',
                        'SDTT_ID',
                        'USER_ID',
                        'person_level',
                        'just_spoke_reason',
                        'just_spoke_level',
                        'call_id',
                        'call_duration',
                        'created_at'
                    )->orderBy('created_at', 'asc');
                },
                'callHistory.user' => function ($q) {
                    $q->select('USER_ID', 'FULL_NAME');
                }
            ])
            ->leftJoin('tbl_esclation_matrix', function ($join) {
                $join->on('mtx_tbl_nds_alarm.MTX_NODE_NAME', '=', 'tbl_esclation_matrix.NODE_NAME')
                    ->where('mtx_tbl_nds_alarm.CATEGORY', '=', 'NSS')
                    ->orOn('mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
                    ->where('mtx_tbl_nds_alarm.CATEGORY', '=', 'BSS');
            })
            ->whereNotIn('mtx_tbl_nds_alarm.id', $alarmIds)

            // ✅ Only BSS
            ->where('mtx_tbl_nds_alarm.Domain', 'BSS')

            // ✅ Only FIRE AND SMOKE
            //->whereRaw("TRIM(mtx_tbl_nds_alarm.rca_name) = 'RCA: FIRE_AND_SMOKE'")
            ->where(function ($q) {
                $q->whereRaw("TRIM(mtx_tbl_nds_alarm.rca_name) = 'RCA: FIRE_AND_SMOKE'")
                    ->orWhereRaw("TRIM(mtx_tbl_nds_alarm.rca_name) = 'RCA :FireSmoke'");
            })
            // ✅ REMOVE MTX Site Type
            // ->where(function ($q) {
            //     $q->whereNotNull('tbl_esclation_matrix.SITE_TYPE')
            //         ->where('tbl_esclation_matrix.SITE_TYPE', '!=', 'MTX');
            // })

            // ✅ REMOVE MTX + HUB Site Type
            ->where(function ($q) {
                $q->whereNotNull('tbl_esclation_matrix.SITE_TYPE')
                    ->whereNotIn('tbl_esclation_matrix.SITE_TYPE', ['MTX', 'HUB']);
            })


            // ✅ Monthly filter
            ->whereBetween(
                DB::raw('DATE(mtx_tbl_nds_alarm.CREATED_AT)'),
                [$startOfMonth, $endOfMonth]
            );

        $data = $query->get();

        $rows = [];

        foreach ($data as $value) {

            $callHistory = $value->callHistory;
            $totalCallCount = $callHistory->count();

            $userName = $lastCallTime = $justSpokeLevel = $justSpokeReason = '-';
            $slaStatus = 'Out of SLA';

            $alarmCreated = $value->alarm_created_at ? \Carbon\Carbon::parse($value->alarm_created_at) : null;
            $dtStart      = $value->MTX_ALARM_START_DATE ? \Carbon\Carbon::parse($value->MTX_ALARM_START_DATE) : null;
            $dtEnd        = $value->MTX_ALARM_END_DATE ? \Carbon\Carbon::parse($value->MTX_ALARM_END_DATE) : null;
            $hpsmStart    = $value->MTX_HPSM_TT_CREATION_DATE ? \Carbon\Carbon::parse($value->MTX_HPSM_TT_CREATION_DATE) : null;
            $sdClose      = ($value->ClosedTime && $value->ClosedTime != '0000-00-00 00:00:00')
                ? \Carbon\Carbon::parse($value->ClosedTime)
                : null;

            $persons = array_fill(1, 11, '-');
            $validLevels = [];
            $attemptCount = 0;

            foreach ($callHistory as $call) {

                if ($call->call_id && $call->call_duration > 0) {
                    $attemptCount++;

                    if (
                        $alarmCreated &&
                        \Carbon\Carbon::parse($call->created_at)->diffInMinutes($alarmCreated) <= 20
                    ) {
                        if (preg_match('/L(\d+)/', $call->person_level, $m)) {
                            $validLevels[(int)$m[1]] = true;
                        }
                    }
                }

                if (preg_match('/L(\d+)/', $call->person_level, $m)) {
                    $lvl = (int)$m[1];
                    if ($lvl >= 1 && $lvl <= 11) {
                        $persons[$lvl] = 'Yes';
                    }
                }
            }

            if ($totalCallCount > 0) {
                $firstCall = $callHistory->first();
                $lastCall  = $callHistory->last();

                $lastCallTime    = optional($lastCall)->created_at ?? '-';
                $justSpokeLevel  = $firstCall->just_spoke_level ?? '-';
                $justSpokeReason = $firstCall->just_spoke_reason ?? '-';
                $userName        = optional($firstCall->user)->FULL_NAME ?? '-';

                $requiredLevels = in_array($value->SITE_TYPE, ['MTX', 'STRATEGIC'])
                    ? range(1, 11)
                    : range(1, 5);

                $slaStatus = empty(array_diff($requiredLevels, array_keys($validLevels)))
                    ? 'Within SLA'
                    : 'Out of SLA';
            }

            // $durationDT = ($dtStart && $dtEnd)
            //     ? $dtStart->diff($dtEnd)->format('%hh %im %ss')
            //     : '-';

            // $durationSD = ($alarmCreated && $sdClose)
            //     ? $alarmCreated->diff($sdClose)->format('%hh %im %ss')
            //     : '-';

            // $durationTT = ($dtStart && $hpsmStart)
            //     ? $dtStart->diff($hpsmStart)->format('%hh %im %ss')
            //     : '-';

            $durationDT = ($dtStart && $dtEnd)
                ? $dtStart->diffInMinutes($dtEnd)
                : '-';


            $durationSD = ($alarmCreated && $sdClose)
                ? $alarmCreated->diffInMinutes($sdClose)
                : '-';


            $durationTT = ($dtStart && $hpsmStart)
                ? $dtStart->diffInMinutes($hpsmStart)
                : '-';

            $MTR = ($alarmCreated && $sdClose)
                ? gmdate('H\h i\m', $sdClose->diffInSeconds($alarmCreated))
                : '-';

            $rows[] = [
                'Category' => $value->CATEGORY,
                'HPSM_TT' => $value->MTX_HPSM_TT,
                'Circle' => $value->MTX_SPAN_CIR_NAME,
                'Node Name' => $value->MTX_NODE_NAME,
                'NSSID' => $value->MTX_NSSID,
                'RCA Name' => $value->rca_name,
                'Site Type' => $value->SITE_TYPE,
                'Site Name' => $value->Site_Name,
                'IP Vendor' => $value->IP_VENDOR,
                'RCS SMS' => $value->RCA,
                'Alarm Start Time' => optional($dtStart)->format('d-M H:i'),
                'HPSMTT TT Start Time' => optional($hpsmStart)->format('d-M H:i'),
                'SD Creation Time' => optional($alarmCreated)->format('d-M H:i'),
                'Alarm End Time' => optional($dtEnd)->format('d-M H:i'),
                'SD Closure Time' => optional($sdClose)->format('d-M H:i'),
                'Duration ( SD Creation Time - SD Closure Time)' => $durationDT,
                'Duration ( DT End time - DT Start Time)' => $durationSD,
                'Duration ( DT Start Time - HPSM TT Start Time)' => $durationTT,
                'SLA Status' => $slaStatus,
                'CC MTR' => $MTR,
                'HPSM MTR' => $value->MTX_MTTR

            ];
        }

        return [
            'columns' => array_keys($rows[0] ?? []),
            'rows' => $rows
        ];
    }



    // ************************ Monthly circle data End ************************ 


    public function sleepingSiteLast30DaysBSSReportFireAndSmoke($circle = null, $IPVendor = null)
    {
        try {
            $startDate = now()->subDays(30)->toDateString();
            $endDate   = now()->toDateString();

            // 🔹 All BSS NSSIDs
            $allNssids = DB::table('tbl_esclation_matrix')
                ->whereNotNull('NSS_ID')
                ->where('Category', 'BSS')
                ->distinct()
                ->pluck('NSS_ID');

            // 🔥 NSSIDs which had FIRE & SMOKE alarms in last 30 days
            $nssidsWithFireSmoke = DB::table('mtx_tbl_nds_alarm')
                ->whereNotNull('MTX_NSSID')
                ->whereBetween(DB::raw('DATE(CREATED_AT)'), [$startDate, $endDate])
                ->where('Domain', 'BSS')
                ->where('CATEGORY', 'BSS')
                ->whereRaw("TRIM(rca_name) = 'RCA: FIRE_AND_SMOKE'");

            if ($circle) {
                $nssidsWithFireSmoke->where('MTX_SPAN_CIR_NAME', $circle);
            }

            if ($IPVendor) {
                $nssidsWithFireSmoke->where('IP_VENDOR', $IPVendor);
            }

            $nssidsWithFireSmoke = $nssidsWithFireSmoke
                ->distinct()
                ->pluck('MTX_NSSID');

            // 🔹 Sleeping NSSIDs for FIRE & SMOKE
            $sleepingNssids = $allNssids->diff($nssidsWithFireSmoke);

            // 🔹 Get their details
            $NSSIDRows = DB::table('tbl_esclation_matrix')
                ->whereIn('NSS_ID', $sleepingNssids)
                ->select(
                    'NSS_ID as NSSID',
                    'Owner_Circle as Circle',
                    'SITE_TYPE as Site_Type',
                    'Site_Name as Site_Name',
                    'IP_VENDOR',
                    'MTX_VTH_ID',
                    'city'
                );

            if ($circle) {
                $NSSIDRows->where('Owner_Circle', $circle);
            }

            $NSSIDRows = $NSSIDRows->orderBy('Circle')->get();

            // 🔹 Build rows (SAME PATTERN)
            $rows = [];
            $srNo = 1;
            foreach ($NSSIDRows as $row) {
                $rows[] = [
                    'SR.NO'        => $srNo++,
                    'NSSID'        => $row->NSSID,
                    'Circle'       => $row->Circle,
                    'Site Type'    => $row->Site_Type,
                    'Site Name'    => $row->Site_Name,
                    'IP Vendor'    => $row->IP_VENDOR,
                    'IP Vendor ID' => $row->MTX_VTH_ID,
                    'City'         => $row->city,
                ];
            }

            return [
                'columns' => [
                    'SR.NO',
                    'NSSID',
                    'Circle',
                    'Site Type',
                    'Site Name',
                    'IP Vendor',
                    'IP Vendor ID',
                    'City',
                    'RCA'
                ],
                'rows'  => $rows,
                'count' => count($rows)
            ];
        } catch (\Exception $e) {
            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }

    public function getHPSMTTCallHistoryFireAndSmoke($circle = null, $IPVendor = null)
    {
        $yesterday = Carbon::yesterday()->toDateString();

        $alarms = MTX_Alarm::select(
            'mtx_tbl_nds_alarm.id',
            'MTX_HPSM_TT',
            'MTX_SPAN_CIR_NAME',
            'MTX_DOMAIN',
            'mtx_tbl_nds_alarm.CREATED_AT',
            'MTX_NSSID',
            'IS_BUNCH_TT',
            'mtx_tbl_nds_alarm.IP_VENDOR',
            'rca_name',
            'RCA',
            'MTX_ALARM_START_DATE',
            'MTX_HPSM_TT_CREATION_DATE',
            'MTX_ALARM_END_DATE',
            'ClosedTime',
            'tbl_esclation_matrix.SITE_TYPE as site_type',
            'tbl_esclation_matrix.Site_Name',
            'tbl_esclation_matrix.MTX_VTH_ID'
        )
            ->whereDate('mtx_tbl_nds_alarm.CREATED_AT', $yesterday)
            ->whereRaw("TRIM(rca_name) = 'RCA: FIRE_AND_SMOKE'"); // 🔹 Filter for FIRE_AND_SMOKE

        if ($circle) {
            $alarms->where('mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME', $circle);
        }

        if ($IPVendor) {
            $alarms->where('mtx_tbl_nds_alarm.IP_VENDOR', $IPVendor);
        }

        $alarms = $alarms->with([
            'callHistory:HPSM_TT,call_history_id,created_at,call_id,caller_number,caller_name,call_duration,person_level,rec_url'
        ])
            ->leftJoin('tbl_esclation_matrix', function ($join) {
                $join->on(function ($q) {
                    $q->on('mtx_tbl_nds_alarm.MTX_NODE_NAME', '=', 'tbl_esclation_matrix.NODE_NAME')
                        ->where('mtx_tbl_nds_alarm.CATEGORY', 'NSS');
                })
                    ->orOn(function ($q) {
                        $q->on('mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
                            ->where('mtx_tbl_nds_alarm.CATEGORY', 'BSS');
                    });
            })
            ->get();

        $rows = [];

        foreach ($alarms as $alarm) {
            $attempts   = count($alarm->callHistory);
            $answered   = $alarm->callHistory->whereNotNull('call_id')->where('call_duration', '>', 0)->count();
            $unanswered = $attempts - $answered;

            // Person-level wise counts
            $levels = range(1, 11);
            $levelData = [];
            foreach ($levels as $level) {
                $levelKey = "L{$level}";
                $answeredCount = $alarm->callHistory
                    ->where('person_level', $levelKey)
                    ->whereNotNull('call_id')
                    ->where('call_duration', '>', 0)
                    ->count();
                $unansweredCount = $alarm->callHistory
                    ->where('person_level', $levelKey)
                    ->count() - $answeredCount;

                $levelData["{$levelKey}-Answered"]   = $answeredCount;
                $levelData["{$levelKey}-Unanswered"] = $unansweredCount;
            }

            // Duration calculations
            $durationSD = $durationDT = $durationTT = '-';
            if ($alarm->CREATED_AT && $alarm->ClosedTime && $alarm->ClosedTime != '0000-00-00 00:00:00') {
                $diff = Carbon::parse($alarm->CREATED_AT)->diff(Carbon::parse($alarm->ClosedTime));
                $hours = $diff->days > 0 ? ($diff->days * 24 + $diff->h) : $diff->h;
                $durationSD = sprintf("%02d:%02d:%02d", $hours, $diff->i, $diff->s);
            }
            if ($alarm->MTX_ALARM_START_DATE && $alarm->MTX_ALARM_END_DATE) {
                $diff = Carbon::parse($alarm->MTX_ALARM_START_DATE)->diff(Carbon::parse($alarm->MTX_ALARM_END_DATE));
                $hours = $diff->days > 0 ? ($diff->days * 24 + $diff->h) : $diff->h;
                $durationDT = sprintf("%02d:%02d:%02d", $hours, $diff->i, $diff->s);
            }
            if ($alarm->MTX_ALARM_START_DATE && $alarm->MTX_HPSM_TT_CREATION_DATE) {
                $diff = Carbon::parse($alarm->MTX_ALARM_START_DATE)->diff(Carbon::parse($alarm->MTX_HPSM_TT_CREATION_DATE));
                $hours = $diff->days > 0 ? ($diff->days * 24 + $diff->h) : $diff->h;
                $durationTT = sprintf("%02d:%02d:%02d", $hours, $diff->i, $diff->s);
            }

            $rows[] = array_merge([
                'HPSM TT' => $alarm->MTX_HPSM_TT,
                'Circle' => $alarm->MTX_SPAN_CIR_NAME,
                'NSSID' => $alarm->MTX_NSSID,
                'Site Type' => $alarm->site_type,
                'Site Name' => $alarm->Site_Name,
                'IP Vendor' => $alarm->IP_VENDOR,
                'IP Vendor ID' => $alarm->MTX_VTH_ID,
                'RCS SMS' => $alarm->RCA,
                'DT Start Time' => $alarm->MTX_ALARM_START_DATE,
                'HPSM TT Start Time' => $alarm->MTX_HPSM_TT_CREATION_DATE,
                'SD Creation Time' => $alarm->CREATED_AT,
                'DT End Time' => $alarm->MTX_ALARM_END_DATE,
                'SD Closure Time' => $alarm->ClosedTime,
                'Duration ( SD Creation Time - SD Closure Time)' => $durationSD,
                'Duration ( DT End time - DT Start Time)' => $durationDT,
                'Duration ( DT Start Time - HPSM TT Start Time)' => $durationTT,
                'Attempts' => $attempts,
                'Answered' => $answered,
                'Unanswered' => $unanswered
            ], $levelData);
        }

        // Build dynamic columns list
        $columns = [
            'HPSM TT',
            'Circle',
            'NSSID',
            'Site Type',
            'Site Name',
            'IP Vendor',
            'IP Vendor ID',
            'RCS SMS',
            'DT Start Time',
            'HPSM TT Start Time',
            'SD Creation Time',
            'DT End Time',
            'SD Closure Time',
            'Duration ( SD Creation Time - SD Closure Time)',
            'Duration ( DT End time - DT Start Time)',
            'Duration ( DT Start Time - HPSM TT Start Time)',
            'Attempts',
            'Answered',
            'Unanswered'
        ];
        foreach (range(1, 11) as $level) {
            $columns[] = "L{$level}-Answered";
            $columns[] = "L{$level}-Unanswered";
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
        ];
    }


    public function syncBSSNSSIDWithEscalationMatrix()
    {
        try {
            $filePath = '/archive/BssInfraEM/PP_BSS_SITE_FILTERS.csv';

            if (!file_exists($filePath)) {
                return ['status' => 'error', 'message' => "CSV file not found at: {$filePath}"];
            }

            $handle = fopen($filePath, 'r');
            if (!$handle) {
                return ['status' => 'error', 'message' => "Unable to open CSV file"];
            }

            // Read header
            $header = fgetcsv($handle);
            $nssIdIndex = array_search('NSS_ID', $header);
            $nodeStatusIndex = array_search('NODE_STATUS', $header);
            $ishubIndex = array_search('ISHUB', $header);
            $strategicIndex = array_search('STRATEGIC_SITES', $header);

            if ($nssIdIndex === false || $nodeStatusIndex === false || $ishubIndex === false || $strategicIndex === false) {
                fclose($handle);
                return ['status' => 'error', 'message' => "Required column missing in CSV"];
            }

            $csvNSSIDs = [];
            $deleteNSSIDs = [];

            // Read CSV rows
            while (($row = fgetcsv($handle)) !== false) {
                $nss = trim($row[$nssIdIndex] ?? '');
                $nodeStatus = strtoupper(trim($row[$nodeStatusIndex] ?? ''));
                $ishub = strtoupper(trim($row[$ishubIndex] ?? ''));
                $strategic = strtoupper(trim($row[$strategicIndex] ?? ''));

                if (!empty($nss)) {
                    $csvNSSIDs[] = $nss;

                    // Extra deletion logic
                    if ($nodeStatus === 'LIVE' && $ishub === 'NO' && $strategic === 'NO') {
                        $deleteNSSIDs[] = $nss;
                    }
                }
            }
            fclose($handle);

            // Existing DB NSS_IDs
            $dbNSSIDs = DB::table('tbl_esclation_matrix_cxx')
                ->where('Category', 'BSS')
                ->pluck('NSS_ID')
                ->toArray();

            // CSV mismatch deletion
            $idsToDelete = array_merge(
                array_diff($dbNSSIDs, $csvNSSIDs), // existing logic
                $deleteNSSIDs                       // extra logic based on NODE_STATUS, ISHUB, STRATEGIC_SITES
            );

            $idsToDelete = array_unique($idsToDelete);

            if (!empty($idsToDelete)) {
                $deleted = DB::table('tbl_esclation_matrix_cxx')
                    ->where('Category', 'BSS')
                    ->whereIn('NSS_ID', $idsToDelete)
                    ->delete();
            } else {
                $deleted = 0;
            }

            \Log::info('BSS NSS_ID Sync Complete', [
                'deleted_count' => $deleted,
                'deleted_nssids' => $idsToDelete,
                'timestamp' => now()
            ]);

            return [
                'status' => 'success',
                'message' => "{$deleted} NSS_ID removed based on CSV + Extra logic",
                'deleted_count' => $deleted,
                'removed_nssids' => $idsToDelete,
                'total_csv_nssids' => count(array_unique($csvNSSIDs)),
                'total_db_nssids' => count($dbNSSIDs)
            ];
        } catch (\Exception $e) {
            \Log::error("Sync Error: " . $e->getMessage());
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }



    // public function syncBSSNSSIDWithEscalationMatrix(Request $request)
    // {
    //     try {
    //         // Step 1: Get all relevant zone records
    //         $query = DB::table('tbl_esclation_matrix_zone');

    //         if ($request->filled('circle')) {
    //             $query->whereRaw('TRIM(UPPER(CIRCLE)) = ?', [trim(strtoupper($request->input('circle')))]);
    //         }

    //         if ($request->filled('zone')) {
    //             $query->whereRaw('TRIM(UPPER(ZONE)) = ?', [trim(strtoupper($request->input('zone')))]);
    //         }

    //         $zoneRecords = $query->get();

    //         if ($zoneRecords->isEmpty()) {
    //             return response()->json([
    //                 'status' => 'warning',
    //                 'message' => 'No matching zone records found to sync.'
    //             ]);
    //         }

    //         // Step 2: Update all matching rows in tbl_esclation_matrix_cxx for each zone record
    //         foreach ($zoneRecords as $zone) {
    //             $circle = trim(strtoupper($zone->CIRCLE));
    //             $zoneName = trim(strtoupper($zone->ZONE));

    //             // Update ALL matching rows in tbl_esclation_matrix_cxx for this circle + zone
    //             $updated = DB::table('tbl_esclation_matrix_cxx')
    //                 ->whereRaw('TRIM(UPPER(Owner_Circle)) = ?', [$circle])
    //                 ->whereRaw('TRIM(UPPER(ZONE)) = ?', [$zoneName])
    //                 ->where('Category', 'BSS')
    //                 ->update([
    //                     'PERSON4'  => $zone->PERSON4,
    //                     'MOB4'     => $zone->MOB4,
    //                     'EMAIL4'   => $zone->EMAIL4,
    //                     'PERSON5'  => $zone->PERSON5,
    //                     'MOB5'     => $zone->MOB5,
    //                     'EMAIL5'   => $zone->EMAIL5,
    //                     'PERSON6'  => $zone->PERSON6,
    //                     'MOB6'     => $zone->MOB6,
    //                     'EMAIL6'   => $zone->EMAIL6,
    //                     'PERSON7'  => $zone->PERSON7,
    //                     'MOB7'     => $zone->MOB7,
    //                     'EMAIL7'   => $zone->EMAIL7,
    //                     'PERSON8'  => $zone->PERSON8,
    //                     'MOB8'     => $zone->MOB8,
    //                     'EMAIL8'   => $zone->EMAIL8,
    //                     'PERSON9'  => $zone->PERSON9,
    //                     'MOB9'     => $zone->MOB9,
    //                     'EMAIL9'   => $zone->EMAIL9,
    //                     'PERSON10' => $zone->PERSON10,
    //                     'MOB10'    => $zone->MOB10,
    //                     'EMAIL10'  => $zone->EMAIL10,
    //                     'PERSON11' => $zone->PERSON11,
    //                     'MOB11'    => $zone->MOB11,
    //                     'EMAIL11'  => $zone->EMAIL11,
    //                 ]);

    //             Log::info("Updated $updated rows for Circle: $circle, Zone: $zoneName");
    //         }

    //         return response()->json([
    //             'status' => 'success',
    //             'message' => 'All matching records updated successfully.'
    //         ]);

    //     } catch (\Exception $e) {
    //         Log::error('syncBSSNSSIDWithEscalationMatrix error: ' . $e->getMessage());

    //         return response()->json([
    //             'status' => 'error',
    //             'message' => $e->getMessage()
    //         ], 500);
    //     }
    // }



    //  BSS and NSS Mail Report//

     public function getBSSNSSAlarmHourlyAPISummaryReport(Request $request)
    {
        try {
            $data = $this->buildBssNssSummaryDataReport($request);

            return response()->json([
                'status' => true,
                'message' => 'Success',
                'data' => $data,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function exportBSSNSSAlarmHourlyAPISummaryReport(Request $request)
    {
        try {
            $yesterday = \Carbon\Carbon::yesterday()->toDateString();
            set_time_limit(0);
            ini_set('memory_limit', '1024M');

            // $summaryData = $this->buildBssNssSummaryDataReport($request);

            $request->merge([
                'start_date' => $yesterday,
                'end_date'   => $yesterday
            ]);

            $summaryData = $this->buildBssNssSummaryDataReport($request);
            //mail html body 
            $mailTable = '
                <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;">
                    BSS Hourly Summary Report<br> Date : ' . $yesterday . '
                </h3>

                <table border="1" cellpadding="5" cellspacing="0" width="100%" style="font-size:11px;border-collapse:collapse;">
                <tr style="background:#17A2B8;color:#fff;">
                    <th>Row Labels</th>
                    <th>Domain</th>
                    <th>Grand Total</th>';

            foreach ($summaryData['hourColumns'] as $hour) {
                $mailTable .= "<th>$hour</th>";
            }
            //$mailTable .= "<th>Grand Total</th>";
            $mailTable .= "</tr>";

            foreach ($summaryData['tableData'] as $row) {

                // ✅ Row total calculate
                $rowTotal = 0;

                // ✅ Row style (color)
                $rowStyle = '';

                if (in_array($row['Row Labels'], ['MTX-Total', 'BSS-Total', 'Grand Total'])) {
                    $rowStyle = "background:#e8f5e9;font-weight:bold;";
                }

                if (in_array($row['Row Labels'], ['Total Missing TT', 'HUB', 'STRATEGIC', 'MTX'])) {
                    $rowStyle = "background:#1b5e20;color:white;";
                }

                if ($row['Row Labels'] == 'If one TT takes 5 min to escalate') {
                    $rowStyle = "background:orange;";
                }

                if (in_array($row['Row Labels'], ['<=5 Min', '<=10 Min', '>10 Min'])) {
                    $rowStyle = "background:#e8f5e9;";
                }

                $rowTotal = 0;

                foreach ($summaryData['hourColumns'] as $hour) {
                    $rowTotal += ($row[$hour] ?? 0);
                }

                $mailTable .= "<tr style='$rowStyle'>";

                // ✅ Label
                $mailTable .= "<td>{$row['Row Labels']}</td>";

                // ✅ Domain logic (same as blade)
                $domain = 'MTX';

                if (in_array($row['Row Labels'], [
                    'MTX-Total',
                    'BSS-Total',
                    'Grand Total',
                    'Total Missing TT',
                    'If one TT takes 5 min to escalate',
                    'HUB',
                    'STRATEGIC',
                    'MTX',
                    '<=5 Min',
                    '<=10 Min',
                    '>10 Min'
                ])) {
                    $domain = '';
                } elseif (in_array($row['Row Labels'], [
                    'RCA: AC_FAIL',
                    'RCA: DG_FAIL_TO_START',
                    'RCA: FIRE_AND_SMOKE',
                    'RCA: HIGH_ROOM_TEMPERATURE',
                    'RCA: LOW_BATTERY',
                    'RCA: RECTIFIER_FAIL'
                ])) {
                    $domain = 'BSS';
                }

                $mailTable .= "<td>{$domain}</td>";
                $mailTable .= "<td style='font-weight:bold;'>$rowTotal</td>";
                // ✅ Hour values
                foreach ($summaryData['hourColumns'] as $hour) {

                    $val = $row[$hour] ?? 0;
                    $rowTotal += $val;

                    $style = "text-align:center;";

                    // 🔴 RED condition
                    if (
                        (
                            in_array($row['Row Labels'], ['HUB', 'STRATEGIC', 'MTX'])
                            && $val > 2
                        )
                        ||
                        (
                            in_array($row['Row Labels'], ['<=5 Min', '<=10 Min', '>10 Min'])
                            && $val > 0
                        )
                    ) {
                        $style .= "background:red;color:white;font-weight:bold;";
                    }

                    $mailTable .= "<td style='$style'>$val</td>";
                }

                // ✅ Grand total column
                // if (in_array($row['Row Labels'], ['<=5 min', '5-10 min', '>10 min'])) {
                //     $mailTable .= "<td></td>";
                // } else {
                //     $mailTable .= "<td style='font-weight:bold;'>$rowTotal</td>";
                // }

                $mailTable .= "</tr>";
            }

            $mailTable .= "</table>";
            //end



            $xml = '<?xml version="1.0" encoding="UTF-8"?>';
            $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';

            // ✅yesterday data
            $xml .= $this->buildSummaryWorksheetXmlReport('Summary', $summaryData['tableData']);
            $detailRows = $this->buildBssNssDetailRowsReport($request);
            $xml .= $this->buildDetailWorksheetXmlReport('Details', $detailRows);


            $xml .= '</Workbook>';

            // mail table


            // ✅ Step 1: File save
            // $fileName = 'MTX_Summary.xls';
            // $filePath = public_path('csvAttech/' . $fileName);

            // $xmlWithBom = "\xEF\xBB\xBF" . $xml;
            // file_put_contents($filePath, $xmlWithBom);

            // //optional
            // clearstatcache();
            // sleep(1);

            //for new csv file
            $fileName = 'MTX_Summary.xls';
            $filePath = public_path('csvAttech/' . $fileName);

            $xmlWithBom = "\xEF\xBB\xBF" . $xml;

            // ✅ overwrite old file with fresh data
            file_put_contents($filePath, $xmlWithBom);

            // ✅ ensure latest file is written properly
            clearstatcache();
            usleep(500000); // 0.5 sec wait

            if (!file_exists($filePath) || filesize($filePath) === 0) {
                throw new \Exception("Excel file not ready: " . $filePath);
            }

            // ✅ retry logic to avoid old/blank attachment
            $filesReady = false;
            $maxRetries = 5;
            $retryCount = 0;

            while ($retryCount < $maxRetries && !$filesReady) {

                clearstatcache();

                if (file_exists($filePath)) {

                    $fileSize = filesize($filePath);

                    if ($fileSize > 0) {
                        $filesReady = true;
                    } else {
                        $retryCount++;
                        sleep(1);
                    }
                } else {
                    $retryCount++;
                    sleep(1);
                }
            }

            if (!$filesReady) {
                throw new \Exception("Excel file not generated properly.");
            }
            //end

            // ✅ Mail config
            //$to ="sneharajgure11@gmail.com";
            $to = "sneharajgure11@gmail.com,pratyush.srivastava@vodafoneidea.com,roshan.gawade@cloudcatch.co,pranoti.bhore@cloudcatch.co";
            $cc = "sneharajgure11@gmail.com,ankit.singh@cloudcatch.co";

            //  $to = "sneharajgure11@gmail.com,pranoti.bhore@cloudcatch.co";
            //  $cc = "sneharajgure11@gmail.com";
            $subject = "BSS Hourly Report";

            // ✅ Step 2: Final Mail
            $final_mail = "
            <html>
                <body style='font-family:Arial'>
                    $mailTable
                    <br><br>
                    Regards,<br>
                    MTX Team
                </body>
            </html>";

            // ✅ Step 3: Mail send
            $attachments = 'MTX_Summary.xls';

            CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $final_mail,
                $attachments
            );
            //end


        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    private function buildBssNssSummaryDataReport(Request $request): array
    {
        $startDate = $this->normalizeDateInputReport($request->input('start_date')) ?? date('Y-m-d');
        $endDate   = $this->normalizeDateInputReport($request->input('end_date')) ?? date('Y-m-d');
        $domain = $request->input('domain') ?? $request->input('Domain');
        $circle = $request->input('circle');
        $alarm = $request->input('alarm');
        $siteType = $request->input('site_type');
        $restoreMinutes = $request->input('restore_minutes');

        $hourColumns = [];
        for ($i = 1; $i <= 24; $i++) {
            $hourColumns[$i] = $i . 'hrs';
        }
        //mtx 
        // $rcaMap = [
        //     'BATTERY VOLTAGE LOW / LOW DC' => 'Battery Voltage Low / LOW DC',
        //     'HIGH ROOM TEMPERATURE' => 'High Room Temperature',
        //     'NODE DOWN' => 'Node Down',
        //     'PAC INPUT FAIL' => 'PAC Input fail',
        //     'PAC FAIL (COMMON ALARM)' => 'PAC fail (Common Alarm)',
        //     'UCS INPUT FAIL' => 'UCS Input fail',
        //     'UPS MAINS FAIL' => 'UPS Mains Fail',
        //     'UPS RECTIFIER MODULE FAIL / UPS INVERTER FAIL' => 'UPS Rectifier Module Fail / UPS Inverter Fail',
        //     'RCA: AC_FAIL' => 'RCA: AC_FAIL',
        //     'RCA: DG_FAIL_TO_START' => 'RCA: DG_FAIL_TO_START',
        //     'RCA: FIRE_AND_SMOKE' => 'RCA: FIRE_AND_SMOKE',
        //     'RCA: HIGH_ROOM_TEMPERATURE' => 'RCA: HIGH_ROOM_TEMPERATURE',
        //     'RCA: LOW_BATTERY' => 'RCA: LOW_BATTERY',
        //     'RCA: RECTIFIER_FAIL' => 'RCA: RECTIFIER_FAIL',
        // ];

        //$rcaMap = [];
        //mtx change
        $rcaMap = [
            'RCA: AC_FAIL' => 'RCA: AC_FAIL',
            'RCA: DG_FAIL_TO_START' => 'RCA: DG_FAIL_TO_START',
            'RCA: FIRE_AND_SMOKE' => 'RCA: FIRE_AND_SMOKE',
            'RCA: HIGH_ROOM_TEMPERATURE' => 'RCA: HIGH_ROOM_TEMPERATURE',
            'RCA: LOW_BATTERY' => 'RCA: LOW_BATTERY',
            'RCA: RECTIFIER_FAIL' => 'RCA: RECTIFIER_FAIL',

            // New alarms merge
            'RCA :ACFAIL' => 'RCA: AC_FAIL',
            'RCA :DGFAILTOSTART' => 'RCA: DG_FAIL_TO_START',
            'RCA :FIRESMOKE' => 'RCA: FIRE_AND_SMOKE',
            'RCA :HIGHROOMTEMPERATURE' => 'RCA: HIGH_ROOM_TEMPERATURE',
            'RCA :LOWBATTERY' => 'RCA: LOW_BATTERY',
            'RCA :RECTIFIERFAIL' => 'RCA: RECTIFIER_FAIL',
        ];
        //mtx change
        $mtxRcas = [];


        // $mtxRcas = [
        //     'Battery Voltage Low / LOW DC',
        //     'High Room Temperature',
        //     'Node Down',
        //     'PAC Input fail',
        //     'PAC fail (Common Alarm)',
        //     'UCS Input fail',
        //     'UPS Mains Fail',
        //     'UPS Rectifier Module Fail / UPS Inverter Fail',
        // ];

        $bssRcas = [
            'RCA: AC_FAIL',
            'RCA: DG_FAIL_TO_START',
            'RCA: FIRE_AND_SMOKE',
            'RCA: HIGH_ROOM_TEMPERATURE',
            'RCA: LOW_BATTERY',
            'RCA: RECTIFIER_FAIL',
        ];

        $query = $this->buildBssNssAlarmQueryReport(
            $startDate,
            $endDate,
            $domain,
            $circle,
            $alarm,
            $siteType,
            $restoreMinutes
        );

        $alarms = $query->get();

        $rcaHourly = [];
        foreach (array_merge($mtxRcas, $bssRcas) as $rcaLabel) {
            $rcaHourly[$rcaLabel] = array_fill(1, 24, 0);
        }

        $ttByHour = array_fill(1, 24, []);
        $allTts = [];

        //hub,strategic,mtx
        $ttByHourSiteType = [
            'HUB' => array_fill(1, 24, []),
            'MTX' => array_fill(1, 24, []),
            'STRATEGIC' => array_fill(1, 24, []),
        ];
        //end

        //<=5,<=10

        //end

        foreach ($alarms as $row) {

            //remove hub count
            $siteTypeVal = strtoupper(trim((string)($row->SITE_TYPE ?? '')));

            if ($siteTypeVal === 'HUB') {
                continue;
            }
            //end
            $rawRca = strtoupper(trim((string)$row->rca_name));
            if (!isset($rcaMap[$rawRca])) {
                continue;
            }


            $label = $rcaMap[$rawRca];

            // ✅ FIRST define hour
            $hour = ((int)$row->alarm_hour) + 1;
            if ($hour < 1 || $hour > 24) {
                continue;
            }





            // $label = $rcaMap[$rawRca];
            // $hour = ((int)$row->alarm_hour) + 1;
            if ($hour < 1 || $hour > 24) {
                continue;
            }

            $rcaHourly[$label][$hour] += 1;

            if (!empty($row->MTX_HPSM_TT)) {
                $ttByHour[$hour][$row->MTX_HPSM_TT] = true;
                $allTts[$row->MTX_HPSM_TT] = true;
            }

            $siteTypeVal = strtoupper(trim((string)($row->SITE_TYPE ?? '')));
            if (in_array($siteTypeVal, ['HUB', 'MTX', 'STRATEGIC']) && !empty($row->MTX_HPSM_TT)) {
                $ttByHourSiteType[$siteTypeVal][$hour][$row->MTX_HPSM_TT] = true;
            }
        }

        $attemptedSet = [];
        if (!empty($allTts)) {
            $attemptedSet = DB::table('call_history')
                ->whereIn('HPSM_TT', array_keys($allTts))
                ->whereNotNull('call_id')
                ->distinct()
                ->pluck('HPSM_TT')
                ->flip()
                ->toArray();
        }

        $closedTT_5 = array_fill(1, 24, 0);
        $closedTT_10 = array_fill(1, 24, 0);
        $closedTT_gt10 = array_fill(1, 24, 0);

        foreach ($alarms as $row) {

            $siteTypeVal = strtoupper(trim((string)($row->SITE_TYPE ?? '')));

            // remove HUB
            if ($siteTypeVal === 'HUB') {
                continue;
            }

            // only STRATEGIC
            if ($siteTypeVal !== 'STRATEGIC') {
                continue;
            }


            $rawRca = strtoupper(trim((string)$row->rca_name));

            // only BSS RCA
            if (!isset($rcaMap[$rawRca])) {
                continue;
            }

            $hour = ((int)$row->alarm_hour) + 1;


            if ($hour < 1 || $hour > 24) {
                continue;
            }

            if (empty($row->MTX_HPSM_TT)) {
                continue;
            }

            // only missing TT
            if (isset($attemptedSet[$row->MTX_HPSM_TT])) {
                continue;
            }

            $alarmCreated = !empty($row->alarm_created_at)
                ? Carbon::parse($row->alarm_created_at)
                : null;

            $sdClose = (!empty($row->ClosedTime) && $row->ClosedTime !== '0000-00-00 00:00:00')
                ? Carbon::parse($row->ClosedTime)
                : null;

            if ($alarmCreated && $sdClose) {

                $minutes = $alarmCreated->diffInMinutes($sdClose);

                if ($minutes <= 5) {
                    $closedTT_5[$hour]++;
                } elseif ($minutes <= 10) {
                    $closedTT_10[$hour]++;
                } else {
                    $closedTT_gt10[$hour]++;
                }
            }
        }


        $mtxTotal = array_fill(1, 24, 0);
        $bssTotal = array_fill(1, 24, 0);
        $grandTotal = array_fill(1, 24, 0);
        $missingTT = array_fill(1, 24, 0);

        //add mtx.hub,stargic
        $missingTTHub = array_fill(1, 24, 0);
        $missingTTMtx = array_fill(1, 24, 0);
        $missingTTStrategic = array_fill(1, 24, 0);

        //end

        foreach (array_keys($hourColumns) as $h) {
            foreach ($mtxRcas as $r) {
                $mtxTotal[$h] += $rcaHourly[$r][$h];
            }
            foreach ($bssRcas as $r) {
                $bssTotal[$h] += $rcaHourly[$r][$h];
            }
            $grandTotal[$h] = $mtxTotal[$h] + $bssTotal[$h];

            $totalTtHour = count($ttByHour[$h]);
            $attemptedTtHour = 0;
            foreach (array_keys($ttByHour[$h]) as $tt) {
                if (isset($attemptedSet[$tt])) {
                    $attemptedTtHour++;
                }
            }
            $missingTT[$h] = max($totalTtHour - $attemptedTtHour, 0);

            // HUB
            $totalHub = count($ttByHourSiteType['HUB'][$h]);
            $attemptHub = 0;
            foreach (array_keys($ttByHourSiteType['HUB'][$h]) as $tt) {
                if (isset($attemptedSet[$tt])) {
                    $attemptHub++;
                }
            }
            $missingTTHub[$h] = max($totalHub - $attemptHub, 0);

            // MTX
            $totalMtx = count($ttByHourSiteType['MTX'][$h]);
            $attemptMtx = 0;
            foreach (array_keys($ttByHourSiteType['MTX'][$h]) as $tt) {
                if (isset($attemptedSet[$tt])) {
                    $attemptMtx++;
                }
            }
            $missingTTMtx[$h] = max($totalMtx - $attemptMtx, 0);

            // STRATEGIC
            $totalStr = count($ttByHourSiteType['STRATEGIC'][$h]);
            $attemptStr = 0;
            foreach (array_keys($ttByHourSiteType['STRATEGIC'][$h]) as $tt) {
                if (isset($attemptedSet[$tt])) {
                    $attemptStr++;
                }
            }
            $missingTTStrategic[$h] = max($totalStr - $attemptStr, 0);
        }

        $tableData = [];
        //mtx alaram
        // foreach ($mtxRcas as $rca) {
        //     $row = ['Row Labels' => $rca, 'Domain' => 'MTX'];
        //     foreach ($hourColumns as $h => $hourLabel) {
        //         $row[$hourLabel] = $rcaHourly[$rca][$h];
        //     }
        //     $tableData[] = $row;
        // }

        // $row = ['Row Labels' => 'MTX-Total', 'Domain' => 'MTX-Total'];
        // foreach ($hourColumns as $h => $hourLabel) {
        //     $row[$hourLabel] = $mtxTotal[$h];
        // }
        // $tableData[] = $row;

        foreach ($bssRcas as $rca) {
            $row = ['Row Labels' => $rca, 'Domain' => 'BSS'];
            foreach ($hourColumns as $h => $hourLabel) {
                $row[$hourLabel] = $rcaHourly[$rca][$h];
            }
            $tableData[] = $row;
        }

        // $row = ['Row Labels' => 'BSS-Total', 'Domain' => 'BSS-Total'];
        // foreach ($hourColumns as $h => $hourLabel) {
        //     $row[$hourLabel] = $bssTotal[$h];
        // }
        // $tableData[] = $row;

        $row = ['Row Labels' => 'Grand Total', 'Domain' => ''];
        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $grandTotal[$h];
        }
        $tableData[] = $row;

        $row = ['Row Labels' => 'Total Missing TT', 'Domain' => ''];
        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $missingTTStrategic[$h];
            //$row[$hourLabel] = $missingTT[$h];
        }
        $tableData[] = $row;

        // // Missing TT - HUB
        // $row = ['Row Labels' => 'HUB', 'Domain' => ''];
        // foreach ($hourColumns as $h => $hourLabel) {
        //     $row[$hourLabel] = $missingTTHub[$h];
        // }
        // $tableData[] = $row;

        // // Missing TT - MTX
        // $row = ['Row Labels' => 'MTX', 'Domain' => ''];
        // foreach ($hourColumns as $h => $hourLabel) {
        //     $row[$hourLabel] = $missingTTMtx[$h];
        // }
        // $tableData[] = $row;

        // Missing TT - STRATEGIC
        $row = ['Row Labels' => 'STRATEGIC', 'Domain' => ''];
        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $missingTTStrategic[$h];
        }
        $tableData[] = $row;


        $row = ['Row Labels' => 'If one TT takes 5 min to escalate', 'Domain' => ''];

        // foreach ($hourColumns as $h => $hourLabel) {
        //     $row[$hourLabel] = $grandTotal[$h] * 5;
        // }
        // $tableData[] = $row;



        // Closed TT <=5 min
        $row = ['Row Labels' => '<=5 Min', 'Domain' => ' '];
        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $closedTT_5[$h];
        }
        $tableData[] = $row;

        // Closed TT <=10 min
        $row = ['Row Labels' => '<=10 Min', 'Domain' => ' '];

        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $closedTT_10[$h];
        }
        $tableData[] = $row;


        // Closed TT >10 min ✅ ADD THIS
        $row = ['Row Labels' => '>10 Min', 'Domain' => ' '];
        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $closedTT_gt10[$h];
        }
        $tableData[] = $row;

        // If one TT takes 5 min to escalate
        $row = ['Row Labels' => 'If one TT takes 5 min to escalate', 'Domain' => ''];
        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $grandTotal[$h] * 5;
        }
        $tableData[] = $row;



        // foreach ($hourColumns as $h => $hourLabel) {
        //     $row[$hourLabel] = $grandTotal[$h] * 5;
        // }
        // $tableData[] = $row;

        return [
            'tableData' => $tableData,
            'hourColumns' => $hourColumns,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'domain' => $domain,
                'circle' => $circle,
                'alarm' => $alarm,
                'site_type' => $siteType,
                'restore_minutes' => $restoreMinutes,
            ],
        ];
    }

    private function buildBssNssAlarmQueryReport(
        string $startDate,
        string $endDate,
        $domain,
        $circle,
        $alarm,
        $siteType,
        $restoreMinutes
    ) {
        $query = DB::table('mtx_tbl_nds_alarm as a')
            ->leftJoin(
                DB::raw('(
                    SELECT NSS_ID, Node_Name, MAX(SITE_TYPE) as SITE_TYPE, MAX(Site_Name) as Site_Name
                    FROM tbl_esclation_matrix
                    WHERE SITE_TYPE IS NOT NULL AND SITE_TYPE != ""
                    GROUP BY NSS_ID, Node_Name
                ) em'),
                function ($join) {
                    // BSS generally maps on NSS_ID, NSS/MTX can map on Node_Name too.
                    $join->on(DB::raw('UPPER(TRIM(a.MTX_NSSID))'), '=', DB::raw('UPPER(TRIM(em.NSS_ID))'))
                        ->orOn(DB::raw('UPPER(TRIM(a.MTX_NODE_NAME))'), '=', DB::raw('UPPER(TRIM(em.Node_Name))'));
                }
            )
            ->select(
                'a.id',
                'a.MTX_HPSM_TT',
                DB::raw('UPPER(TRIM(a.rca_name)) as rca_name'),
                'a.CATEGORY',
                DB::raw('HOUR(COALESCE(a.CREATED_AT, a.CREATED_TIME)) as alarm_hour'),
                DB::raw('COALESCE(a.CREATED_AT, a.CREATED_TIME) as alarm_created_at'),
                'em.SITE_TYPE',
                DB::raw('COALESCE(em.Site_Name, "") as Site_Name'),
                'a.MTX_SPAN_CIR_NAME',
                'a.MTX_NODE_NAME',
                'a.MTX_NSSID',
                'a.IP_VENDOR',
                'a.RCA',
                'a.MTX_ALARM_START_DATE',
                'a.MTX_ALARM_START_TIME',
                'a.MTX_ALARM_END_DATE',
                'a.MTX_ALARM_END_TIME',
                'a.MTX_HPSM_TT_CREATION_DATE',
                'a.ClosedTime',
                'a.MTX_MTTR',
                DB::raw('COALESCE(a.CREATED_AT, a.CREATED_TIME) as alarm_datetime')
            )
            ->whereIn('a.CURRENT_STATUS', ['OPEN', 'CLOSE'])
            ->whereNotNull('a.MTX_HPSM_TT')
            ->whereBetween(DB::raw('DATE(COALESCE(a.CREATED_AT, a.CREATED_TIME))'), [$startDate, $endDate])
            ->where(function ($q) {
                $q->where('a.IS_BUNCH_TT', 'NO')
                    ->orWhereNull('a.IS_BUNCH_TT');
            });

        if (!empty($domain)) {
            $query->where('a.CATEGORY', $domain);
        } else {
            $query->whereIn('a.CATEGORY', ['NSS', 'BSS']);
        }

        if (!empty($circle)) {
            $circles = is_array($circle) ? $circle : explode(',', (string)$circle);
            $query->whereIn('a.MTX_SPAN_CIR_NAME', $circles);
        }

        if (!empty($alarm)) {
            $alarms = is_array($alarm) ? $alarm : explode(',', (string)$alarm);
            $alarms = array_map(function ($v) {
                return strtoupper(trim($v));
            }, $alarms);
            $query->whereIn(DB::raw('UPPER(TRIM(a.rca_name))'), $alarms);
        }

        if (!empty($siteType)) {
            $types = is_array($siteType) ? $siteType : explode(',', (string)$siteType);
            $query->where(function ($q) use ($types) {
                foreach ($types as $type) {
                    $q->orWhere(DB::raw('LOWER(em.SITE_TYPE)'), 'LIKE', '%' . strtolower(trim($type)) . '%');
                }
            });
        }

        if (!empty($restoreMinutes)) {
            $query->whereRaw("
                TIMESTAMPDIFF(
                    MINUTE,
                    CONCAT(a.MTX_ALARM_START_DATE,' ',a.MTX_ALARM_START_TIME),
                    CONCAT(a.MTX_ALARM_END_DATE,' ',a.MTX_ALARM_END_TIME)
                ) <= ?
            ", [(int)$restoreMinutes]);
        }

        $query->where(function ($q) {
            $q->orWhere(function ($sub) {
                $sub->whereIn(DB::raw('UPPER(TRIM(a.rca_name))'), [
                    'RCA: AC_FAIL',
                    'RCA: DG_FAIL_TO_START',
                    'RCA: FIRE_AND_SMOKE',
                    'RCA: HIGH_ROOM_TEMPERATURE',
                    'RCA: LOW_BATTERY',
                    'RCA: RECTIFIER_FAIL',

                    // NEW
                    'RCA :ACFAIL',
                    'RCA :DGFAILTOSTART',
                    'RCA :FIRESMOKE',
                    'RCA :HIGHROOMTEMPERATURE',
                    'RCA :LOWBATTERY',
                    'RCA :RECTIFIERFAIL',
                ])->where('a.CATEGORY', 'BSS');
            });

            $q->orWhere(function ($sub) {
                $sub->whereIn(DB::raw('UPPER(TRIM(a.rca_name))'), [
                    'BATTERY VOLTAGE LOW / LOW DC',
                    'HIGH ROOM TEMPERATURE',
                    'NODE DOWN',
                    'PAC INPUT FAIL',
                    'PAC FAIL (COMMON ALARM)',
                    'UCS INPUT FAIL',
                    'UPS MAINS FAIL',
                    'UPS RECTIFIER MODULE FAIL / UPS INVERTER FAIL',
                ])->whereIn('a.CATEGORY', ['MTX', 'NSS']);
            });
        });

        $query->whereRaw("
            NOT (
                COALESCE(UPPER(TRIM(em.SITE_TYPE)), '') = 'HUB'
                AND UPPER(TRIM(a.rca_name)) IN (
                    'RCA: AC_FAIL',
                    'RCA: DG_FAIL_TO_START',
                    'RCA: RECTIFIER_FAIL'
                )
            )
        ");

        return $query;
    }

    private function normalizeDateInputReport($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }

        try {
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $value)) {
                return Carbon::createFromFormat('d-m-Y', $value)->format('Y-m-d');
            }

            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function parseDateAndTimeReport($dateValue, $timeValue): ?Carbon
    {
        if (empty($dateValue) && empty($timeValue)) {
            return null;
        }

        $dateValue = trim((string)$dateValue);
        $timeValue = trim((string)$timeValue);

        if ($dateValue === '' && $timeValue !== '') {
            try {
                return Carbon::parse($timeValue);
            } catch (\Throwable $e) {
                return null;
            }
        }

        // If date already includes time, parse date part directly.
        if ($dateValue !== '' && preg_match('/\d{2}:\d{2}(:\d{2})?/', $dateValue)) {
            try {
                return Carbon::parse($dateValue);
            } catch (\Throwable $e) {
                return null;
            }
        }

        $combined = trim($dateValue . ' ' . $timeValue);

        try {
            return Carbon::parse($combined);
        } catch (\Throwable $e) {
            try {
                return $dateValue !== '' ? Carbon::parse($dateValue) : null;
            } catch (\Throwable $e2) {
                return null;
            }
        }
    }

    private function buildSummaryWorksheetXmlReport(string $sheetName, array $tableData): string
    {
        $safeSheetName = preg_replace('/[\\\\\\/\\*\\?\\:\\[\\]]/', '-', $sheetName);
        $xml = '<Worksheet ss:Name="' . htmlspecialchars(substr($safeSheetName, 0, 31)) . '"><Table>';

        if (empty($tableData)) {
            $xml .= '</Table></Worksheet>';
            return $xml;
        }

        $headers = array_keys(reset($tableData));
        $xml .= '<Row>';
        foreach ($headers as $header) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($header) . '</Data></Cell>';
        }
        $xml .= '<Cell><Data ss:Type="String">Grand Total</Data></Cell>';
        $xml .= '</Row>';

        foreach ($tableData as $row) {
            $xml .= '<Row>';
            $sum = 0;
            foreach ($row as $key => $value) {
                $type = is_numeric($value) ? 'Number' : 'String';
                if ($key !== 'Row Labels' && $key !== 'Domain') {
                    $sum += (int)$value;
                }
                $xml .= '<Cell><Data ss:Type="' . $type . '">' . htmlspecialchars((string)$value) . '</Data></Cell>';
            }
            $xml .= '<Cell><Data ss:Type="Number">' . $sum . '</Data></Cell>';
            $xml .= '</Row>';
        }

        $xml .= '</Table></Worksheet>';
        return $xml;
    }

    private function buildBssNssDetailRowsReport(Request $request, $date = null): array
    {
        if ($date) {
            $request->merge([
                'start_date' => $date,
                'end_date'   => $date
            ]);
        }

        $summaryData = $this->buildBssNssSummaryDataReport($request);
        $filters = $summaryData['filters'];

        $rows = $this->buildBssNssAlarmQueryReport(
            $filters['start_date'],
            $filters['end_date'],
            $filters['domain'],
            $filters['circle'],
            $filters['alarm'],
            $filters['site_type'],
            $filters['restore_minutes']
        )
            ->orderBy('a.id')
            ->get();

        $tts = [];
        foreach ($rows as $row) {
            if (!empty($row->MTX_HPSM_TT)) {
                $tts[$row->MTX_HPSM_TT] = true;
            }
        }

        $callHistory = [];
        if (!empty($tts)) {
            $callHistory = DB::table('call_history as ch')
                ->leftJoin('user_master as u', 'ch.USER_ID', '=', 'u.USER_ID')
                ->whereIn('ch.HPSM_TT', array_keys($tts))
                ->orderBy('ch.created_at', 'asc')
                ->select(
                    'ch.HPSM_TT',
                    'ch.call_id',
                    'ch.call_duration',
                    'ch.person_level',
                    'ch.just_spoke_level',
                    'ch.just_spoke_reason',
                    'ch.created_at',
                    'u.FULL_NAME as user_name'
                )
                ->get()
                ->groupBy('HPSM_TT')
                ->toArray();
        }

        $detailRows = [];
        foreach ($rows as $row) {
            $calls = collect($callHistory[$row->MTX_HPSM_TT] ?? []);
            $totalAttempt = $calls->whereNotNull('call_id')->count();
            $totalAnswered = $calls->filter(function ($c) {
                return !empty($c->call_id) && (int)$c->call_duration > 0;
            })->count();

            $persons = array_fill(1, 12, '-');
            $validLevels = [];

            $alarmCreated = !empty($row->alarm_created_at) ? Carbon::parse($row->alarm_created_at) : null;
            $dtStart = $this->parseDateAndTimeReport($row->MTX_ALARM_START_DATE ?? null, $row->MTX_ALARM_START_TIME ?? null);
            $dtEnd = $this->parseDateAndTimeReport($row->MTX_ALARM_END_DATE ?? null, $row->MTX_ALARM_END_TIME ?? null);
            $hpsmStart = !empty($row->MTX_HPSM_TT_CREATION_DATE) ? Carbon::parse($row->MTX_HPSM_TT_CREATION_DATE) : null;
            $sdClose = (!empty($row->ClosedTime) && $row->ClosedTime !== '0000-00-00 00:00:00')
                ? Carbon::parse($row->ClosedTime)
                : null;

            foreach ($calls as $call) {
                if (!empty($call->person_level) && preg_match('/L(\d+)/', $call->person_level, $m)) {
                    $lvl = (int)$m[1];
                    if ($lvl >= 1 && $lvl <= 12) {
                        $persons[$lvl] = 'Yes';
                    }
                    if ($alarmCreated && !empty($call->created_at) && $alarmCreated->diffInMinutes(Carbon::parse($call->created_at)) <= 20) {
                        $validLevels[$lvl] = true;
                    }
                }
            }

            $siteType = strtoupper(trim((string)($row->SITE_TYPE ?? '')));
            $requiredLevels = in_array($siteType, ['MTX', 'STRATEGIC'], true) ? range(1, 12) : range(1, 5);
            $slaStatus = empty(array_diff($requiredLevels, array_keys($validLevels))) ? 'Within SLA' : 'Out of SLA';

            $firstCall = $calls->first();
            $lastCall = $calls->last();
            $durationSD = ($alarmCreated && $sdClose) ? $alarmCreated->diff($sdClose)->format('%hh %im %ss') : '-';
            $durationDT = ($dtStart && $dtEnd) ? $dtStart->diff($dtEnd)->format('%hh %im %ss') : '-';
            $durationTT = ($dtStart && $hpsmStart) ? $dtStart->diff($hpsmStart)->format('%hh %im %ss') : '-';
            $ccMtr = ($alarmCreated && $sdClose) ? gmdate('H\h i\m', $sdClose->diffInSeconds($alarmCreated)) : '-';

            $detailRows[] = [
                $row->CATEGORY ?? '',
                $row->MTX_HPSM_TT ?? '',
                $row->MTX_SPAN_CIR_NAME ?? '',
                $row->MTX_NODE_NAME ?? '',
                $row->MTX_NSSID ?? '',
                $row->rca_name ?? '',
                $row->SITE_TYPE ?? '',
                $row->Site_Name ?? '',
                $row->IP_VENDOR ?? '',
                $row->RCA ?? '',
                $dtStart ? $dtStart->format('d-M H:i') : '-',
                $hpsmStart ? $hpsmStart->format('d-M H:i') : '-',
                $alarmCreated ? $alarmCreated->format('d-M H:i') : '-',
                $dtEnd ? $dtEnd->format('d-M H:i') : '-',
                $sdClose ? $sdClose->format('d-M H:i') : '-',
                $durationSD,
                $durationDT,
                $durationTT,
                $slaStatus,
                $ccMtr,
                $row->MTX_MTTR ?? '-',
                $totalAttempt,
                $totalAnswered,
                $persons[1],
                $persons[2],
                $persons[3],
                $persons[4],
                $persons[5],
                $persons[6],
                $persons[7],
                $persons[8],
                $persons[9],
                $persons[10],
                $persons[11],
                $persons[12],
                $firstCall->just_spoke_level ?? '-',
                $firstCall->just_spoke_reason ?? '-',
                !empty($lastCall->created_at) ? Carbon::parse($lastCall->created_at)->format('Y-m-d H:i:s') : '-',
                $firstCall->user_name ?? '-',
            ];
        }

        return $detailRows;
    }

    private function buildDetailWorksheetXmlReport(string $sheetName, array $rows): string
    {
        $headers = [
            'Category',
            'HPSM_TT',
            'Circle',
            'Node Name',
            'NSSID',
            'RCA Name',
            'Site Type',
            'Site Name',
            'IP Vendor',
            'RCS SMS',
            'Alarm Start Time',
            'HPSMTT TT Start Time',
            'SD Creation Time',
            'DT End Time',
            'SD Closure Time',
            'Duration ( SD Creation Time - SD Closure Time)',
            'Duration ( DT End time - DT Start Time)',
            'Duration ( DT Start Time - HPSM TT Start Time)',
            'SLA Status',
            'CC MTR',
            'HPSM MTR',
            'Total Attempt Call',
            'Total Answered Call',
            'PERSON1',
            'PERSON2',
            'PERSON3',
            'PERSON4',
            'PERSON5',
            'PERSON6',
            'PERSON7',
            'PERSON8',
            'PERSON9',
            'PERSON10',
            'PERSON11',
            'PERSON12',
            'Just Spoke Level',
            'Just Spoke Reason',
            'Last Call Attempted',
            'Login',
        ];

        $safeSheetName = preg_replace('/[\\\\\\/\\*\\?\\:\\[\\]]/', '-', $sheetName);
        $xml = '<Worksheet ss:Name="' . htmlspecialchars(substr($safeSheetName, 0, 31)) . '"><Table>';
        $xml .= '<Row>';
        foreach ($headers as $header) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($header) . '</Data></Cell>';
        }
        $xml .= '</Row>';

        foreach ($rows as $row) {
            $xml .= '<Row>';
            foreach ($row as $value) {
                $type = is_numeric($value) ? 'Number' : 'String';
                $xml .= '<Cell><Data ss:Type="' . $type . '">' . htmlspecialchars((string)$value) . '</Data></Cell>';
            }
            $xml .= '</Row>';
        }

        $xml .= '</Table></Worksheet>';
        return $xml;
    }





    //   NSS Mail Report//







    //end


    /**
     * Build SLA completion % buckets (same population & rules as generateSlaCsvForDate),
     * render HTML summary table + dynamic highlights, and send mail.
     * Report date, recipients, subject, and attachments are fixed in code (no request body).
     */
    public function sendDailyTtReportWithSummaryMail()
    {
        try {
            $reportDate = Carbon::yesterday()->format('Y-m-d');
            $to = 'ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co,pratyush.srivastava@vodafoneidea.com';
            $cc = 'ankit.singh@cloudcatch.co';
            $subject = 'TT SLA summary  | ' .  $reportDate;

            $bundle = $this->buildDailyTtSlaSummaryAndDetailRowsForDate($reportDate);
            $bucketData = $bundle['bucketData'];
            $detailRows = $bundle['detailRows'];
            $trendData = $this->buildDailyTtSlaStrategicTrendBucketData($reportDate, 5);

            $xml = '<?xml version="1.0" encoding="UTF-8"?>';
            $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
            $xml .= $this->buildDailyTtSlaSummaryWorksheetXml('Summary', $bucketData);
            $xml .= $this->buildDailyTtSlaTrendWorksheetXml('Daily Trend', $trendData);
            $xml .= $this->buildDailyTtSlaRowDataWorksheetXml('Row Data', $detailRows);
            $xml .= '</Workbook>';

            $csvDirectory = public_path('csvAttech');
            if (!is_dir($csvDirectory)) {
                mkdir($csvDirectory, 0755, true);
            }
            $attachmentName = 'daily_tt_sla_summary.xls';
            $filePath = $csvDirectory . DIRECTORY_SEPARATOR . $attachmentName;
            $xmlWithBom = "\xEF\xBB\xBF" . $xml;
            file_put_contents($filePath, $xmlWithBom);
            clearstatcache();
            sleep(1);

            $html = $this->buildDailyTtSlaSummaryMailHtml($reportDate, $bucketData, $trendData);

            CustomHelpers::sendMailWithFileAttachDailyAutoMail($to, $cc, $subject, $html, $attachmentName);

            return response()->json([
                'status' => true,
                'message' => 'Summary mail sent.',
                'report_date' => $reportDate,
            ]);
        } catch (\Throwable $th) {
            Log::error('sendDailyTtReportWithSummaryMail failed', [
                'message' => $th->getMessage(),
                'line' => $th->getLine(),
                'file' => $th->getFile(),
            ]);

            return response()->json([
                'status' => false,
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    /**
     * Same alarm set as generateSlaCsvForDate (BSS, closed SD, exclusions).
     */
    private function getAlarmsForSlaSummaryMail(string $date)
    {
        $alarmIds = ChildAlarms::pluck('ALARM_ID');

        return MTX_Alarm::select(
            'mtx_tbl_nds_alarm.id',
            'mtx_tbl_nds_alarm.MTX_HPSM_TT',
            'mtx_tbl_nds_alarm.CATEGORY',
            'mtx_tbl_nds_alarm.MTX_NSSID',
            'mtx_tbl_nds_alarm.MTX_NODE_NAME',
            'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
            'mtx_tbl_nds_alarm.rca_name',
            DB::raw('mtx_tbl_nds_alarm.created_at as alarm_created_at'),
            'mtx_tbl_nds_alarm.MTX_ALARM_END_DATE',
            'mtx_tbl_nds_alarm.MTX_ALARM_START_DATE',
            'mtx_tbl_nds_alarm.MTX_HPSM_TT_CREATION_DATE',
            'mtx_tbl_nds_alarm.IP_VENDOR',
            'mtx_tbl_nds_alarm.RCA',
            'mtx_tbl_nds_alarm.rca_name',
            'tbl_esclation_matrix.SITE_TYPE',
            'tbl_esclation_matrix.Site_Name',
            'mtx_tbl_nds_alarm.MTX_MTTR',
            'mtx_tbl_nds_alarm.ClosedTime',
            'mtx_tbl_nds_alarm.rca_name'
        )
            ->with([
                'callHistory' => function ($q) {
                    $q->select(
                        'call_history_id',
                        'HPSM_TT',
                        'SDTT_ID',
                        'USER_ID',
                        'person_level',
                        'call_duration',
                        'call_id',
                        'just_spoke_reason',
                        'just_spoke_level',
                        'created_at',
                        'event'
                    )->orderBy('created_at', 'asc');
                },
                'callHistory.user' => function ($q) {
                    $q->select('USER_ID', 'FULL_NAME');
                },
            ])
            ->leftJoin(
                'tbl_esclation_matrix',
                'mtx_tbl_nds_alarm.MTX_NSSID',
                '=',
                'tbl_esclation_matrix.NSS_ID'
            )

            ->whereNotIn('mtx_tbl_nds_alarm.id', $alarmIds)

            ->where('mtx_tbl_nds_alarm.Domain', 'BSS')

            // MTX remove
            ->where('tbl_esclation_matrix.SITE_TYPE', '!=', 'MTX')

            // HUB remove strict
            ->where('tbl_esclation_matrix.SITE_TYPE', '!=', 'HUB')

            ->where(function ($q) {
                $q->where('mtx_tbl_nds_alarm.IS_BUNCH_TT', 'NO')
                    ->orWhereNull('mtx_tbl_nds_alarm.IS_BUNCH_TT');
            })

            ->whereDate('mtx_tbl_nds_alarm.CREATED_AT', $date)

            ->get();
    }

    private function classifySlaCompletionPercentBucket(float $pct): string
    {
        if ($pct <= 0) {
            return '0%';
        }
        if ($pct <= 10) {
            return '1% to 10%';
        }
        if ($pct <= 20) {
            return '10% to 20%';
        }
        if ($pct <= 50) {
            return '20% to 50%';
        }
        if ($pct <= 75) {
            return '50% to 75%';
        }
        if ($pct <= 90) {
            return '75% to 90%';
        }
        if ($pct < 100) {
            return '>90% to <100%';
        }

        return '100%';
    }

    /**
     * Same as Excel % format on (X/MIN(Z,Y)): X = levels attempted, Y = required count, Z = can escalate till level.
     * Returns value on 0–100 scale (e.g. 20 for 20%).
     */
    private function dailyTtPercentSlaMetFromExcelRatio(int $levelsAttempted, int $requiredCount, int $canEscalatedTillLevel): float
    {
        $denom = min($canEscalatedTillLevel, $requiredCount);
        if ($denom < 1) {
            return 0.0;
        }

        return (100.0 * $levelsAttempted) / $denom;
    }

    /**
     * Excel nested IF breaks when Z is duration-based (e.g. 166) because Z<=Y is never true.
     * Aligned with AA: use cap = MIN(Z,Y). Equivalent to: =IF(MIN(Z,Y)<=X,"Within SLA","Out of SLA")
     * (same as checking X >= MIN(Z,Y) for positive cap).
     */
    private function dailyTtSlaStatusFromMinCap(int $levelsAttemptedX, int $requiredCountY, int $canEscalatedZ): string
    {
        $cap = min($canEscalatedZ, $requiredCountY);
        if ($cap < 1) {
            return 'Out of SLA';
        }

        return $levelsAttemptedX >= $cap ? 'Within SLA' : 'Out of SLA';
    }

    private function buildDailyTtSlaCompletionBucketsForDate(string $date): array
    {
        return $this->buildDailyTtSlaSummaryAndDetailRowsForDate($date)['bucketData'];
    }

    /**
     * One pass over alarms (same as generateSlaCsvForDate filters): bucket summary + detail rows for XLS.
     *
     * @return array{bucketData: array, detailRows: array<int, array<int, mixed>>}
     */
    private function buildDailyTtSlaSummaryAndDetailRowsForDate(string $date): array
    {
        $criteriaOrder = [
            '0%',
            '1% to 10%',
            '10% to 20%',
            '20% to 50%',
            '50% to 75%',
            '75% to 90%',
            '>90% to <100%',
            '100%',
        ];

        $buckets = [];
        foreach ($criteriaOrder as $c) {
            $buckets[$c] = 0;
        }

        $data = $this->getAlarmsForSlaSummaryMail($date);
        $detailRows = [];

        foreach ($data as $row) {
            $sdCreationTime = Carbon::parse($row->alarm_created_at);
            $sdClosureTime = optional($row->ClosedTime) ? Carbon::parse($row->ClosedTime) : null;
            $duration_sd_creation_to_closure = ($sdClosureTime)
                ? $sdCreationTime->diffInMinutes($sdClosureTime, false)
                : -1;

            if (!$sdClosureTime || $duration_sd_creation_to_closure < 0) {
                continue;
            }

            $siteUpper = strtoupper((string) $row->SITE_TYPE);
            $requiredLevels = in_array($row->SITE_TYPE, ['STRATEGIC', 'MTX'], true)
                ? range(1, 11)
                : range(1, 5);

            $validLevels = [];
            if ($row->callHistory && $row->callHistory->count()) {
                $createdAt = Carbon::parse($row->alarm_created_at);
                $validLevels = $row->callHistory
                    ->filter(function ($c) use ($createdAt) {
                        return $c->call_duration > 0
                            && Carbon::parse($c->created_at)->diffInMinutes($createdAt) <= 20;
                    })
                    ->pluck('person_level')
                    ->map(function ($l) {
                        return (int) filter_var($l, FILTER_SANITIZE_NUMBER_INT);
                    })
                    ->unique()
                    ->values()
                    ->all();
            }

            $requiredCount = count($requiredLevels);
            $levelsAttemptedCount = count($validLevels);
            $canEscalatedTillLevel = (int) floor((float) $duration_sd_creation_to_closure / self::DAILY_TT_ESCALATION_DIVISOR_MINUTES);
            $pct = round($this->dailyTtPercentSlaMetFromExcelRatio($levelsAttemptedCount, $requiredCount, $canEscalatedTillLevel), 4);

            $bucketKey = $this->classifySlaCompletionPercentBucket((float) $pct);

            if (in_array($siteUpper, ['STRATEGIC', 'VTH'], true)) {
                $buckets[$bucketKey]++;
            }

            $userName = '-';
            if ($row->callHistory->count()) {
                $firstCall = $row->callHistory->first();
                if ($firstCall && $firstCall->USER_ID && $firstCall->user) {
                    $userName = $firstCall->user->FULL_NAME ?? '-';
                }
            }
            $slaStatus = $this->dailyTtSlaStatusFromMinCap($levelsAttemptedCount, $requiredCount, $canEscalatedTillLevel);

            $dtStartTime = optional($row->MTX_ALARM_START_DATE) ? Carbon::parse($row->MTX_ALARM_START_DATE) : null;
            $dtEndTime = optional($row->MTX_ALARM_END_DATE) ? Carbon::parse($row->MTX_ALARM_END_DATE) : null;
            $hpsmTTStartTime = optional($row->MTX_HPSM_TT_CREATION_DATE) ? Carbon::parse($row->MTX_HPSM_TT_CREATION_DATE) : null;

            $duration_dt_end_to_start = $dtStartTime && $dtEndTime ? $dtStartTime->diffInMinutes($dtEndTime) : 0;
            $duration_dt_start_to_hpsm_tt = $dtStartTime && $hpsmTTStartTime ? $hpsmTTStartTime->diffInMinutes($dtStartTime) : 0;

            $totalAttemptCall = $row->callHistory->count();
            $totalAnsweredCall = $row->callHistory
                ->filter(function ($c) {
                    return strtoupper($c->event ?? '') === 'CONNECTED'
                        && ($c->call_duration === null || $c->call_duration > 0);
                })
                ->count() > 0 ? 1 : 0;

            $personDetails = array_fill(1, 12, '-');
            $lastCallAttempted = '-';
            $justSpokeLevel = '-';
            $justSpokeReason = '-';
            foreach ($row->callHistory as $call) {
                $level = (int) filter_var($call->person_level, FILTER_SANITIZE_NUMBER_INT);
                if ($level >= 1 && $level <= 12) {
                    $personDetails[$level] = 'Yes';
                }
                if ($call->call_duration > 0) {
                    $lastCallAttempted = optional($call->created_at)->format('d-M H:i') ?? '-';
                    $justSpokeLevel = $call->just_spoke_level ?: '-';
                    $justSpokeReason = $call->just_spoke_reason ?: '-';
                }
            }

            $SDStartTime = $dtStartTime ? $dtStartTime->format('d-M H:i') : '-';
            $hpsmttCreateTime = $hpsmTTStartTime ? $hpsmTTStartTime->format('d-M H:i') : '-';
            $ccCreateTime = $sdCreationTime->format('d-M H:i');
            $dtEndTimeFmt = $dtEndTime ? $dtEndTime->format('d-M H:i') : '-';
            $sdttCloserTime = $sdClosureTime ? $sdClosureTime->format('d-M H:i') : '-';

            $MTR = '-';
            if ($sdClosureTime) {
                $totalMinutes = $sdClosureTime->diffInMinutes($sdCreationTime);
                $hours = intdiv($totalMinutes, 60);
                $minutes = $totalMinutes % 60;
                $MTR = sprintf('%02dh %02dm', $hours, $minutes);
            }

            $pctSlaMetDisplay = round($pct, 2);

            $detailRows[] = [
                $row->CATEGORY,
                $row->MTX_HPSM_TT,
                $row->MTX_SPAN_CIR_NAME,
                $row->MTX_NODE_NAME,
                $row->MTX_NSSID,
                $row->rca_name,
                $row->SITE_TYPE,
                $row->Site_Name,
                $row->IP_VENDOR,
                $row->RCA ?? '',
                $SDStartTime,
                $hpsmttCreateTime,
                $ccCreateTime,
                $dtEndTimeFmt,
                $sdttCloserTime,
                $duration_sd_creation_to_closure,
                $duration_dt_end_to_start,
                $duration_dt_start_to_hpsm_tt,
                $slaStatus,
                $MTR,
                $row->MTX_MTTR,
                $totalAttemptCall,
                $totalAnsweredCall,
                (int) $levelsAttemptedCount,
                (int) $requiredCount,
                (int) $canEscalatedTillLevel,
                (float) $pctSlaMetDisplay,
                $slaStatus,
                $personDetails[1] ?? '-',
                $personDetails[2] ?? '-',
                $personDetails[3] ?? '-',
                $personDetails[4] ?? '-',
                $personDetails[5] ?? '-',
                $personDetails[6] ?? '-',
                $personDetails[7] ?? '-',
                $personDetails[8] ?? '-',
                $personDetails[9] ?? '-',
                $personDetails[10] ?? '-',
                $personDetails[11] ?? '-',
                $personDetails[12] ?? '-',
                $justSpokeLevel,
                $justSpokeReason,
                $lastCallAttempted,
                $userName,
            ];
        }

        $total = array_sum($buckets);

        $pctContrib = [];
        foreach ($criteriaOrder as $c) {
            $pctContrib[$c] = $total > 0 ? round(100 * $buckets[$c] / $total, 0) : 0.0;
        }

        $bucketData = [
            'buckets' => $buckets,
            'total' => $total,
            'pct_contrib' => $pctContrib,
            'criteria_order' => $criteriaOrder,
        ];

        return [
            'bucketData' => $bucketData,
            'detailRows' => $detailRows,
        ];
    }

    /**
     * STRATEGIC+VTH bucket data for the last N days ending on $endDate (inclusive).
     *
     * @return array<int, array{date: string, label: string, bucketData: array}>
     */
    private function buildDailyTtSlaStrategicTrendBucketData(string $endDate, int $days = 5): array
    {
        $trend = [];
        $end = Carbon::parse($endDate)->startOfDay();

        for ($i = 0; $i < $days; $i++) {
            $date = $end->copy()->subDays($i)->format('Y-m-d');
            $trend[] = [
                'date' => $date,
                'label' => Carbon::parse($date)->format('j-M-y'),
                'bucketData' => $this->buildDailyTtSlaSummaryAndDetailRowsForDate($date)['bucketData'],
            ];
        }

        return $trend;
    }

    private function buildDailyTtSlaSummaryWorksheetXml(string $sheetName, array $bucketData): string
    {
        $criteriaOrder = $bucketData['criteria_order'];
        $buckets = $bucketData['buckets'];
        $total = $bucketData['total'];
        $pctContrib = $bucketData['pct_contrib'];

        $safeSheetName = preg_replace('/[\\\\\\/\\*\\?\\:\\[\\]]/', '-', $sheetName);
        $xml = '<Worksheet ss:Name="' . htmlspecialchars(substr($safeSheetName, 0, 31)) . '"><Table>';

        $headers = ['Criteria', 'STRATEGIC', '% Contribution'];
        $xml .= '<Row>';
        foreach ($headers as $header) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($header) . '</Data></Cell>';
        }
        $xml .= '</Row>';

        foreach ($criteriaOrder as $label) {
            $xml .= '<Row>';
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($label) . '</Data></Cell>';
            $xml .= '<Cell><Data ss:Type="Number">' . (int) $buckets[$label] . '</Data></Cell>';
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string) (int) $pctContrib[$label] . '%') . '</Data></Cell>';
            $xml .= '</Row>';
        }

        $xml .= '<Row>';
        $xml .= '<Cell><Data ss:Type="String">Total</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="Number">' . (int) $total . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="String">100%</Data></Cell>';
        $xml .= '</Row>';

        $xml .= '</Table></Worksheet>';

        return $xml;
    }

    private function buildDailyTtSlaTrendWorksheetXml(string $sheetName, array $trendData): string
    {
        if (empty($trendData)) {
            return '';
        }

        $criteriaOrder = $trendData[0]['bucketData']['criteria_order'];
        $safeSheetName = preg_replace('/[\\\\\\/\\*\\?\\:\\[\\]]/', '-', $sheetName);
        $xml = '<Worksheet ss:Name="' . htmlspecialchars(substr($safeSheetName, 0, 31)) . '"><Table>';

        $xml .= '<Row>';
        $xml .= '<Cell><Data ss:Type="String">STRATEGIC Criteria</Data></Cell>';
        foreach ($trendData as $day) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($day['label']) . '</Data></Cell>';
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($day['label']) . '</Data></Cell>';
        }
        $xml .= '</Row>';

        $xml .= '<Row>';
        $xml .= '<Cell><Data ss:Type="String"></Data></Cell>';
        foreach ($trendData as $day) {
            $xml .= '<Cell><Data ss:Type="String">No. of TTs</Data></Cell>';
            $xml .= '<Cell><Data ss:Type="String">% Contribution</Data></Cell>';
        }
        $xml .= '</Row>';

        foreach ($criteriaOrder as $label) {
            $xml .= '<Row>';
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($label) . '</Data></Cell>';
            foreach ($trendData as $day) {
                $buckets = $day['bucketData']['buckets'];
                $pctContrib = $day['bucketData']['pct_contrib'];
                $xml .= '<Cell><Data ss:Type="Number">' . (int) $buckets[$label] . '</Data></Cell>';
                $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string) (int) $pctContrib[$label] . '%') . '</Data></Cell>';
            }
            $xml .= '</Row>';
        }

        $xml .= '<Row>';
        $xml .= '<Cell><Data ss:Type="String">Total</Data></Cell>';
        foreach ($trendData as $day) {
            $xml .= '<Cell><Data ss:Type="Number">' . (int) $day['bucketData']['total'] . '</Data></Cell>';
            $xml .= '<Cell><Data ss:Type="String">100%</Data></Cell>';
        }
        $xml .= '</Row>';

        $xml .= '</Table></Worksheet>';

        return $xml;
    }

    private function buildDailyTtSlaRowDataWorksheetHeaders(): array
    {
        return [
            'Category',
            'HPSM_TT',
            'Circle',
            'Node Name',
            'NSSID',
            'RCA Name',
            'Site Type',
            'Site Name',
            'IP Vendor',
            'RCS SMS',
            'DT Start Time',
            'HPSMTT TT Start Time',
            'SD Creation Time',
            'DT End Time',
            'SD Closure Time',
            'Duration ( SD Creation Time - SD Closure Time)',
            'Duration ( DT End time - DT Start Time)',
            'Duration ( DT Start Time - HPSM TT Start Time)',
            'SLA Status',
            'CC MTR',
            'HPSM MTR',
            'Total Attempt Call',
            'Total Answered Call',
            'No. of Level Attempted',
            'No. of Level to be Attempted',
            'Can be escalated till level',
            '% SLA met',
            '1.5',
            'PERSON1',
            'PERSON2',
            'PERSON3',
            'PERSON4',
            'PERSON5',
            'PERSON6',
            'PERSON7',
            'PERSON8',
            'PERSON9',
            'PERSON10',
            'PERSON11',
            'PERSON12',
            'Just Spoke Level',
            'Just Spoke Reason',
            'Last Call Attempted',
            'Login',
        ];
    }

    private function buildDailyTtSlaRowDataWorksheetXml(string $sheetName, array $rows): string
    {
        $headers = $this->buildDailyTtSlaRowDataWorksheetHeaders();
        $safeSheetName = preg_replace('/[\\\\\\/\\*\\?\\:\\[\\]]/', '-', $sheetName);
        $xml = '<Worksheet ss:Name="' . htmlspecialchars(substr($safeSheetName, 0, 31)) . '"><Table>';
        $xml .= '<Row>';
        foreach ($headers as $header) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($header) . '</Data></Cell>';
        }
        $xml .= '</Row>';

        foreach ($rows as $row) {
            $xml .= '<Row>';
            foreach ($row as $value) {
                if (is_int($value) || is_float($value)) {
                    $xml .= '<Cell><Data ss:Type="Number">' . htmlspecialchars((string) $value) . '</Data></Cell>';
                } elseif ($value !== null && $value !== '' && is_numeric($value)) {
                    $xml .= '<Cell><Data ss:Type="Number">' . htmlspecialchars((string) $value) . '</Data></Cell>';
                } else {
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string) $value) . '</Data></Cell>';
                }
            }
            $xml .= '</Row>';
        }

        $xml .= '</Table></Worksheet>';

        return $xml;
    }

    private function buildDailyTtSlaSummaryMailHtml(string $reportDate, array $bucketData, array $trendData = []): string
    {
        $criteriaOrder = $bucketData['criteria_order'];
        $buckets = $bucketData['buckets'];
        $total = $bucketData['total'];
        $pctContrib = $bucketData['pct_contrib'];

        $th = 'padding:8px;border:1px solid #333;background:#c00000;color:#fff;font-weight:bold;text-align:center;';
        $td = 'padding:6px;border:1px solid #333;text-align:center;';
        $tdLeft = 'padding:6px;border:1px solid #333;text-align:left;';

        $tableRows = '';
        foreach ($criteriaOrder as $label) {
            $tableRows .= '<tr>'
                . '<td style="' . $tdLeft . '">' . htmlspecialchars($label) . '</td>'
                . '<td style="' . $td . '">' . (int) $buckets[$label] . '</td>'
                . '<td style="' . $td . '">' . (int) $pctContrib[$label] . '%</td>'
                . '</tr>';
        }

        $tableRows .= '<tr style="font-weight:bold;background:#f2f2f2;">'
            . '<td style="' . $tdLeft . '">Total</td>'
            . '<td style="' . $td . '">' . (int) $total . '</td>'
            . '<td style="' . $td . '">100%</td>'
            . '</tr>';

        $trendTable = '';
        if (!empty($trendData)) {
            $dateHeaderCells = '';
            $subHeaderCells = '';
            foreach ($trendData as $day) {
                $dateHeaderCells .= '<th colspan="2" style="' . $th . '">' . htmlspecialchars($day['label']) . '</th>';
                $subHeaderCells .= '<th style="' . $th . '">No. of TTs</th>'
                    . '<th style="' . $th . '">% Contribution</th>';
            }

            $trendRows = '';
            foreach ($criteriaOrder as $label) {
                $trendRows .= '<tr><td style="' . $tdLeft . '">' . htmlspecialchars($label) . '</td>';
                foreach ($trendData as $day) {
                    $dayBuckets = $day['bucketData']['buckets'];
                    $dayPct = $day['bucketData']['pct_contrib'];
                    $trendRows .= '<td style="' . $td . '">' . (int) $dayBuckets[$label] . '</td>'
                        . '<td style="' . $td . '">' . (int) $dayPct[$label] . '%</td>';
                }
                $trendRows .= '</tr>';
            }

            $trendRows .= '<tr style="font-weight:bold;background:#f2f2f2;">'
                . '<td style="' . $tdLeft . '">Total</td>';
            foreach ($trendData as $day) {
                $trendRows .= '<td style="' . $td . '">' . (int) $day['bucketData']['total'] . '</td>'
                    . '<td style="' . $td . '">100%</td>';
            }
            $trendRows .= '</tr>';

            $trendTable = '<table style="border-collapse:collapse;width:100%;margin:24px 0;" cellpadding="0" cellspacing="0">'
                . '<thead>'
                . '<tr><th rowspan="2" style="' . $th . '">STRATEGIC Criteria</th>' . $dateHeaderCells . '</tr>'
                . '<tr>' . $subHeaderCells . '</tr>'
                . '</thead><tbody>'
                . $trendRows
                . '</tbody></table>';
        }

        return '<html><body style="font-family:Arial,sans-serif;font-size:14px;color:#222;">'
            . '<p>Hi,</p>'
            . '<p>Daily SLA TT Summary</p>'
            . '<table style="border-collapse:collapse;width:100%;max-width:500px;margin:16px 0;" cellpadding="0" cellspacing="0">'
            . '<thead><tr>'
            . '<th style="' . $th . '">Criteria</th>'
            . '<th style="' . $th . '">STRATEGIC</th>'
            . '<th style="' . $th . '">% Contribution</th>'
            . '</tr></thead><tbody>'
            . $tableRows
            . '</tbody></table>'
            . $trendTable
            . '<p>Regards,<br>CloudCatch MTX SmartDesk Team<br><small>System generated mail | ' . htmlspecialchars($reportDate) . '</small></p>'
            . '</body></html>';
    }

    /**
     * SLA XLS mailer with two tabs:
     * 1) TT escalated D-1
     * 2) Overall month
     *
     * Includes both BSS and NSS category records.
     */
    public function sendSlaEscalatedD1AndMonthlyReportMail()
    {
        try {
            $reportDate = Carbon::yesterday()->format('Y-m-d');
            $yesterdayStart = Carbon::yesterday()->startOfDay();
            $yesterdayEnd = Carbon::yesterday()->endOfDay();
            $monthStart = Carbon::yesterday()->copy()->startOfMonth()->startOfDay();
            $monthEnd = Carbon::yesterday()->copy()->endOfMonth()->endOfDay();

            $sheet1Rows = $this->buildSlaRowsForDateRange($yesterdayStart, $yesterdayEnd);
            $sheet2Rows = $this->buildSlaRowsForDateRange($monthStart, $monthEnd);

            $xml = '<?xml version="1.0" encoding="UTF-8"?>';
            $xml .= '<?mso-application progid="Excel.Sheet"?>';
            $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
            $xml .= $this->buildSlaWorksheetXml('SLA report D-1', $sheet1Rows);
            $xml .= $this->buildSlaWorksheetXml('Overall SLA report for Month', $sheet2Rows);
            $xml .= '</Workbook>';

            $directory = public_path('csvAttech');
            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            $attachmentName = 'sla_d1_and_monthly_report.xls';
            $filePath = $directory . DIRECTORY_SEPARATOR . $attachmentName;
            file_put_contents($filePath, "\xEF\xBB\xBF" . $xml);
            clearstatcache();
            sleep(1);

            if (!file_exists($filePath) || filesize($filePath) === 0) {
                throw new \RuntimeException('SLA XLS file not ready: ' . $filePath);
            }

            $mailAttachmentName = $attachmentName;
            $maxDirectAttachBytes = 8 * 1024 * 1024; // keep below common mail gateway thresholds
            if (filesize($filePath) > $maxDirectAttachBytes) {
                $zipName = 'sla_d1_and_monthly_report.zip';
                $zipPath = $directory . DIRECTORY_SEPARATOR . $zipName;
                if (file_exists($zipPath)) {
                    @unlink($zipPath);
                }

                $zip = new \ZipArchive();
                $zipStatus = $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
                if ($zipStatus !== true) {
                    throw new \RuntimeException('Unable to create zip for SLA attachment.');
                }
                $zip->addFile($filePath, $attachmentName);
                $zip->close();

                if (!file_exists($zipPath) || filesize($zipPath) === 0) {
                    throw new \RuntimeException('SLA ZIP file not ready: ' . $zipPath);
                }

                $mailAttachmentName = $zipName;
            }

            $to = 'ankit.singh@cloudcatch.co,pratyush.srivastava@vodafoneidea.com,roshan.gawade@cloudcatch.co';
            $cc = 'ankit.singh@cloudcatch.co';
            $subject = 'SLA report for TT escalated D-1 and Overall SLA report for Month - ' . $reportDate;
            $mailContent = '<html><body style="font-family:Arial,sans-serif;">Please find attached SLA XLS report.<br><br>Regards,<br>CloudCatch MTX SmartDesk Team</body></html>';

            CustomHelpers::sendMailWithFileAttachDailyAutoMail($to, $cc, $subject, $mailContent, $mailAttachmentName);

            return response()->json([
                'status' => true,
                'message' => 'SLA D-1 and monthly XLS report mailed successfully.',
                'report_date' => $reportDate,
                'attachment' => $mailAttachmentName,
            ]);
        } catch (\Throwable $th) {
            Log::error('sendSlaEscalatedD1AndMonthlyReportMail failed', [
                'message' => $th->getMessage(),
                'line' => $th->getLine(),
                'file' => $th->getFile(),
            ]);

            return response()->json([
                'status' => false,
                'message' => $th->getMessage(),
            ], 500);
        }
    }

    private function buildSlaReportHeaders(): array
    {
        return [
            'Category',
            'HPSM_TT',
            'Circle',
            'Node Name',
            'NSSID',
            'RCA Name',
            'Site Type',
            'Site Name',
            'IP Vendor',
            'RCS SMS',
            'Alarm Start Time',
            'HPSMTT TT Start Time',
            'SD Creation Time',
            'DT End Time',
            'SD Closure Time',
            'Duration ( SD Creation Time - SD Closure Time)',
            'Duration ( DT End time - DT Start Time)',
            'Duration ( DT Start Time - HPSM TT Start Time)',
            'SLA Status',
            'CC MTR',
            'HPSM MTR',
            'Total Attempt Call',
            'Total Answered Call',
            'PERSON1',
            'PERSON2',
            'PERSON3',
            'PERSON4',
            'PERSON5',
            'PERSON6',
            'PERSON7',
            'PERSON8',
            'PERSON9',
            'PERSON10',
            'PERSON11',
            'PERSON12',
            'Just Spoke Level',
            'Just Spoke Reason',
            'Last Call Attempted',
            'Login',
            'Hours',
        ];
    }

    private function buildSlaWorksheetXml(string $sheetName, array $rows): string
    {
        $headers = $this->buildSlaReportHeaders();
        $safeSheetName = preg_replace('/[\\\\\\/\\*\\?\\:\\[\\]]/', '-', $sheetName);
        $xml = '<Worksheet ss:Name="' . htmlspecialchars(substr($safeSheetName, 0, 31)) . '"><Table>';
        $xml .= '<Row>';
        foreach ($headers as $header) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($header) . '</Data></Cell>';
        }
        $xml .= '</Row>';

        foreach ($rows as $row) {
            $xml .= '<Row>';
            foreach ($headers as $header) {
                $value = $row[$header] ?? '';
                if (is_int($value) || is_float($value)) {
                    $xml .= '<Cell><Data ss:Type="Number">' . htmlspecialchars((string) $value) . '</Data></Cell>';
                } elseif ($value !== '' && $value !== null && is_numeric($value)) {
                    $xml .= '<Cell><Data ss:Type="Number">' . htmlspecialchars((string) $value) . '</Data></Cell>';
                } else {
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string) $value) . '</Data></Cell>';
                }
            }
            $xml .= '</Row>';
        }

        $xml .= '</Table></Worksheet>';

        return $xml;
    }

    private function buildSlaRowsForDateRange(Carbon $startDateTime, Carbon $endDateTime): array
    {
        $alarmIds = ChildAlarms::pluck('ALARM_ID');

        $rowsData = MTX_Alarm::select(
            'mtx_tbl_nds_alarm.id',
            'mtx_tbl_nds_alarm.MTX_HPSM_TT',
            'mtx_tbl_nds_alarm.CATEGORY',
            'mtx_tbl_nds_alarm.MTX_NSSID',
            'mtx_tbl_nds_alarm.MTX_NODE_NAME',
            'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
            'mtx_tbl_nds_alarm.rca_name',
            DB::raw('mtx_tbl_nds_alarm.created_at as alarm_created_at'),
            'mtx_tbl_nds_alarm.MTX_ALARM_END_DATE',
            'mtx_tbl_nds_alarm.MTX_ALARM_START_DATE',
            'mtx_tbl_nds_alarm.MTX_HPSM_TT_CREATION_DATE',
            'mtx_tbl_nds_alarm.IP_VENDOR',
            'mtx_tbl_nds_alarm.RCA',
            DB::raw('COALESCE(em_bss.SITE_TYPE, em_nss.SITE_TYPE) as SITE_TYPE'),
            DB::raw('COALESCE(em_bss.Site_Name, em_nss.Site_Name) as Site_Name'),
            'mtx_tbl_nds_alarm.MTX_MTTR',
            'mtx_tbl_nds_alarm.ClosedTime'
        )
            ->with([
                'callHistory' => function ($q) {
                    $q->select(
                        'call_history_id',
                        'HPSM_TT',
                        'SDTT_ID',
                        'USER_ID',
                        'person_level',
                        'call_duration',
                        'just_spoke_reason',
                        'just_spoke_level',
                        'created_at',
                        'event'
                    )->orderBy('created_at', 'asc');
                },
                'callHistory.user' => function ($q) {
                    $q->select('USER_ID', 'FULL_NAME');
                },
            ])
            ->leftJoin('tbl_esclation_matrix as em_nss', function ($join) {
                $join->on('mtx_tbl_nds_alarm.MTX_NODE_NAME', '=', 'em_nss.NODE_NAME')
                    ->whereRaw("UPPER(TRIM(mtx_tbl_nds_alarm.CATEGORY)) = 'NSS'");
            })
            ->leftJoin('tbl_esclation_matrix as em_bss', function ($join) {
                $join->on('mtx_tbl_nds_alarm.MTX_NSSID', '=', 'em_bss.NSS_ID')
                    ->whereRaw("UPPER(TRIM(mtx_tbl_nds_alarm.CATEGORY)) = 'BSS'");
            })
            ->whereNotIn('mtx_tbl_nds_alarm.id', $alarmIds)
            ->whereRaw("UPPER(TRIM(mtx_tbl_nds_alarm.CATEGORY)) IN ('BSS','NSS')")
            ->whereNotNull('mtx_tbl_nds_alarm.MTX_HPSM_TT')
            ->whereNotNull('mtx_tbl_nds_alarm.ClosedTime')
            ->where(function ($q) {
                $q->where('mtx_tbl_nds_alarm.IS_BUNCH_TT', 'NO')
                    ->orWhereNull('mtx_tbl_nds_alarm.IS_BUNCH_TT');
            })

            ->whereBetween('mtx_tbl_nds_alarm.CREATED_AT', [
                $startDateTime->format('Y-m-d H:i:s'),
                $endDateTime->format('Y-m-d H:i:s'),
            ])
            ->orderBy('mtx_tbl_nds_alarm.CREATED_AT')
            ->get();

        $rows = [];
        foreach ($rowsData as $value) {
            $callHistory = $value->callHistory;
            $alarmCreated = $value->alarm_created_at ? Carbon::parse($value->alarm_created_at) : null;
            $dtStart = $value->MTX_ALARM_START_DATE ? Carbon::parse($value->MTX_ALARM_START_DATE) : null;
            $dtEnd = $value->MTX_ALARM_END_DATE ? Carbon::parse($value->MTX_ALARM_END_DATE) : null;
            $hpsmStart = $value->MTX_HPSM_TT_CREATION_DATE ? Carbon::parse($value->MTX_HPSM_TT_CREATION_DATE) : null;
            $sdClose = ($value->ClosedTime && $value->ClosedTime != '0000-00-00 00:00:00') ? Carbon::parse($value->ClosedTime) : null;

            if (!$alarmCreated || !$sdClose) {
                continue;
            }

            $requiredLevels = in_array($value->SITE_TYPE, ['STRATEGIC', 'MTX'], true) ? range(1, 11) : range(1, 5);
            $validLevels = [];
            if ($callHistory && $callHistory->count()) {
                $validLevels = $callHistory
                    ->filter(function ($c) use ($alarmCreated) {
                        return $c->call_duration > 0 && Carbon::parse($c->created_at)->diffInMinutes($alarmCreated) <= 20;
                    })
                    ->pluck('person_level')
                    ->map(function ($l) {
                        return (int) filter_var($l, FILTER_SANITIZE_NUMBER_INT);
                    })
                    ->unique()
                    ->values()
                    ->all();
            }

            $requiredCount = count($requiredLevels);
            $levelsAttemptedCount = count($validLevels);
            $durationSdMinutes = $alarmCreated->diffInMinutes($sdClose, false);
            if ($durationSdMinutes < 0) {
                continue;
            }
            $canEscalatedTillLevel = (int) floor((float) $durationSdMinutes / self::DAILY_TT_ESCALATION_DIVISOR_MINUTES);
            $slaStatus = $this->dailyTtSlaStatusFromMinCap($levelsAttemptedCount, $requiredCount, $canEscalatedTillLevel);

            $durationDtMinutes = ($dtStart && $dtEnd) ? $dtStart->diffInMinutes($dtEnd) : 0;
            $durationTtMinutes = ($dtStart && $hpsmStart) ? $hpsmStart->diffInMinutes($dtStart) : 0;
            $hours = round($durationSdMinutes / 60, 2);

            $totalAttemptCall = $callHistory->count();
            $totalAnsweredCall = $callHistory
                ->filter(function ($c) {
                    return strtoupper($c->event ?? '') === 'CONNECTED' && ($c->call_duration === null || $c->call_duration > 0);
                })
                ->count() > 0 ? 1 : 0;

            $personDetails = array_fill(1, 12, '-');
            $lastCallAttempted = '-';
            $justSpokeLevel = '-';
            $justSpokeReason = '-';
            $login = '-';

            foreach ($callHistory as $call) {
                $level = (int) filter_var($call->person_level, FILTER_SANITIZE_NUMBER_INT);
                if ($level >= 1 && $level <= 12) {
                    $personDetails[$level] = 'Yes';
                }

                if ($call->call_duration > 0) {
                    $lastCallAttempted = optional($call->created_at)->format('d-M H:i') ?? '-';
                    $justSpokeLevel = $call->just_spoke_level ?: '-';
                    $justSpokeReason = $call->just_spoke_reason ?: '-';
                }
            }

            if ($callHistory->count()) {
                $firstCall = $callHistory->first();
                if ($firstCall && $firstCall->USER_ID && $firstCall->user) {
                    $login = $firstCall->user->FULL_NAME ?? '-';
                }
            }

            $totalMinutes = $sdClose->diffInMinutes($alarmCreated);
            $mtrHours = intdiv($totalMinutes, 60);
            $mtrMinutes = $totalMinutes % 60;
            $MTR = sprintf('%02dh %02dm', $mtrHours, $mtrMinutes);

            $rows[] = [
                'Category' => strtoupper(trim((string) $value->CATEGORY)),
                'HPSM_TT' => $value->MTX_HPSM_TT,
                'Circle' => $value->MTX_SPAN_CIR_NAME,
                'Node Name' => $value->MTX_NODE_NAME,
                'NSSID' => $value->MTX_NSSID,
                'RCA Name' => $value->rca_name,
                'Site Type' => $value->SITE_TYPE,
                'Site Name' => $value->Site_Name,
                'IP Vendor' => $value->IP_VENDOR,
                'RCS SMS' => $value->RCA,
                'Alarm Start Time' => optional($dtStart)->format('d-M H:i'),
                'HPSMTT TT Start Time' => optional($hpsmStart)->format('d-M H:i'),
                'SD Creation Time' => optional($alarmCreated)->format('d-M H:i'),
                'DT End Time' => optional($dtEnd)->format('d-M H:i'),
                'SD Closure Time' => optional($sdClose)->format('d-M H:i'),
                'Duration ( SD Creation Time - SD Closure Time)' => $durationSdMinutes,
                'Duration ( DT End time - DT Start Time)' => $durationDtMinutes,
                'Duration ( DT Start Time - HPSM TT Start Time)' => $durationTtMinutes,
                'SLA Status' => $slaStatus,
                'CC MTR' => $MTR,
                'HPSM MTR' => $value->MTX_MTTR,
                'Total Attempt Call' => $totalAttemptCall,
                'Total Answered Call' => $totalAnsweredCall,
                'PERSON1' => $personDetails[1] ?? '-',
                'PERSON2' => $personDetails[2] ?? '-',
                'PERSON3' => $personDetails[3] ?? '-',
                'PERSON4' => $personDetails[4] ?? '-',
                'PERSON5' => $personDetails[5] ?? '-',
                'PERSON6' => $personDetails[6] ?? '-',
                'PERSON7' => $personDetails[7] ?? '-',
                'PERSON8' => $personDetails[8] ?? '-',
                'PERSON9' => $personDetails[9] ?? '-',
                'PERSON10' => $personDetails[10] ?? '-',
                'PERSON11' => $personDetails[11] ?? '-',
                'PERSON12' => $personDetails[12] ?? '-',
                'Just Spoke Level' => $justSpokeLevel,
                'Just Spoke Reason' => $justSpokeReason,
                'Last Call Attempted' => $lastCallAttempted,
                'Login' => $login,
                'Hours' => $hours,
            ];
        }

        return $rows;
    }

    public function downloadShiftRawTtReport(Request $request)
    {
        try {
            $reportDateInput = trim((string) $request->get('date', ''));
            if ($reportDateInput === '') {
                $reportDateInput = Carbon::yesterday()->toDateString();
            }

            $reportDate = Carbon::parse($reportDateInput)->format('Y-m-d');
            $shiftInput = strtolower(trim((string) $request->get('shift', 'all')));

            $shiftMap = [
                '1' => 'shift_1',
                'shift1' => 'shift_1',
                'shift_1' => 'shift_1',
                'first' => 'shift_1',
                '2' => 'shift_2',
                'shift2' => 'shift_2',
                'shift_2' => 'shift_2',
                'second' => 'shift_2',
                '3' => 'shift_3',
                'shift3' => 'shift_3',
                'shift_3' => 'shift_3',
                'third' => 'shift_3',
                'all' => 'all',
            ];

            $shiftKey = $shiftMap[$shiftInput] ?? 'all';

            $startDateTime = Carbon::parse($reportDate . ' 08:00:00');
            $endDateTime = Carbon::parse($reportDate . ' 08:00:00')->addDay();

            if ($shiftKey === 'shift_1') {
                $startDateTime = Carbon::parse($reportDate . ' 08:00:00');
                $endDateTime = Carbon::parse($reportDate . ' 15:00:00');
            } elseif ($shiftKey === 'shift_2') {
                $startDateTime = Carbon::parse($reportDate . ' 15:00:00');
                $endDateTime = Carbon::parse($reportDate . ' 22:00:00');
            } elseif ($shiftKey === 'shift_3') {
                $startDateTime = Carbon::parse($reportDate . ' 22:00:00');
                $endDateTime = Carbon::parse($reportDate . ' 08:00:00')->addDay();
            }

            $rows = DB::table('mtx_tbl_nds_alarm as a')
                ->leftJoin('call_history as ch', 'ch.SDTT_ID', '=', 'a.MTX_UT_ID')
                ->leftJoin('user_master as u', 'ch.USER_ID', '=', 'u.USER_ID')
                ->whereIn('a.MTX_HPSM_TT', [
                    'SN_IM_30042026_280155',
                    'SN_IM_30042026_280421',
                ])
                ->select(
                    'a.id',
                    'a.MTX_UT_ID',
                    'a.MTX_HPSM_TT',
                    'a.CURRENT_STATUS',
                    'a.MTX_SPAN_CIR_NAME',
                    'a.MTX_CITY',
                    'a.MTX_ZONE',
                    'a.MTX_SUB_ZONE',
                    'a.CATEGORY',
                    'a.Domain',
                    'a.MTX_NODE_NAME',
                    'a.MTX_NSSID',
                    'a.IP_VENDOR',
                    'a.rca_name',
                    'a.MTX_ALARM_START_DATE',
                    'a.MTX_ALARM_START_TIME',
                    'a.MTX_ALARM_END_DATE', // ✅ added
                    'a.MTX_HPSM_TT_CREATION_DATE',
                    'a.MTX_HPSM_TT_CREATION_TIME',
                    'a.CREATED_AT',
                    'a.ClosedTime',
                    'a.json_rcvd_time',
                    DB::raw('COUNT(ch.call_history_id) as total_call_attempt'),
                    DB::raw("SUM(CASE WHEN UPPER(COALESCE(ch.event, '')) = 'CONNECTED' OR COALESCE(ch.call_duration, 0) > 0 THEN 1 ELSE 0 END) as total_call_received"),
                    DB::raw('SUM(COALESCE(ch.call_duration, 0)) as total_call_duration'),
                    DB::raw('GROUP_CONCAT(DISTINCT u.USER_NAME ORDER BY u.USER_NAME SEPARATOR ", ") as login_user_names'),
                    DB::raw('MAX(ch.created_at) as last_call_attempt_time'),
                    DB::raw('MAX(ch.agent_pickup_time) as last_agent_pickup_time')
                )
                ->groupBy(
                    'a.id',
                    'a.MTX_UT_ID',
                    'a.MTX_HPSM_TT',
                    'a.CURRENT_STATUS',
                    'a.MTX_SPAN_CIR_NAME',
                    'a.MTX_CITY',
                    'a.MTX_ZONE',
                    'a.MTX_SUB_ZONE',
                    'a.CATEGORY',
                    'a.Domain',
                    'a.MTX_NODE_NAME',
                    'a.MTX_NSSID',
                    'a.IP_VENDOR',
                    'a.rca_name',
                    'a.MTX_ALARM_START_DATE',
                    'a.MTX_ALARM_START_TIME',
                    'a.MTX_ALARM_END_DATE', // ✅ added
                    'a.MTX_HPSM_TT_CREATION_DATE',
                    'a.MTX_HPSM_TT_CREATION_TIME',
                    'a.CREATED_AT',
                    'a.ClosedTime',
                    'a.json_rcvd_time'
                )
                ->orderByRaw('COALESCE(a.CREATED_AT, a.CREATED_TIME) ASC')
                ->get();

            $filename = 'shift_raw_tt_report_' . $reportDate . '_' . $shiftKey . '.csv';

            $headers = [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ];

            $csvHeaders = [
                'Shift',
                'Alarm ID',
                'UT ID',
                'HPSM TT',
                'Current Status',
                'Category',
                'Domain',
                'Circle',
                'City',
                'Zone',
                'Sub Zone',
                'Node Name',
                'NSSID',
                'IP Vendor',
                'RCA Name',
                'Alarm Start Date', // ✅ added
                'Alarm End Date',   // ✅ added
                'HPSM Open Time',
                'JSON Received Time',
                'SD TT Created Time',
                'Closed Time',
                'Total Call Attempt',
                'Total Call Received',
                'Call Duration',
                'Login User Name',
                'Last Call Attempt Time',
                'Last Agent Pickup Time',
            ];

            return response()->streamDownload(function () use ($rows, $csvHeaders) {
                $handle = fopen('php://output', 'w');
                fwrite($handle, "\xEF\xBB\xBF");
                fputcsv($handle, $csvHeaders);

                foreach ($rows as $row) {

                    $createdAt = !empty($row->CREATED_AT) ? Carbon::parse($row->CREATED_AT) : null;

                    $shiftLabel = '-';
                    if ($createdAt) {
                        $timeOnly = $createdAt->format('H:i:s');
                        if ($timeOnly >= '08:00:00' && $timeOnly < '15:00:00') {
                            $shiftLabel = 'Shift 1 (08:00-15:00)';
                        } elseif ($timeOnly >= '15:00:00' && $timeOnly < '22:00:00') {
                            $shiftLabel = 'Shift 2 (15:00-22:00)';
                        } else {
                            $shiftLabel = 'Shift 3 (22:00-08:00)';
                        }
                    }

                    $hpsmOpen = $this->parseDateAndTimeReport(
                        $row->MTX_HPSM_TT_CREATION_DATE,
                        $row->MTX_HPSM_TT_CREATION_TIME
                    );

                    $sdCreated = !empty($row->CREATED_AT) ? Carbon::parse($row->CREATED_AT) : null;

                    $callDurationSeconds = max(0, (int) ($row->total_call_duration ?? 0));
                    $callDurationFormatted = gmdate('H:i:s', $callDurationSeconds);

                    fputcsv($handle, [
                        $shiftLabel,
                        $row->id,
                        $row->MTX_UT_ID,
                        $row->MTX_HPSM_TT,
                        $row->CURRENT_STATUS,
                        $row->CATEGORY,
                        $row->Domain,
                        $row->MTX_SPAN_CIR_NAME,
                        $row->MTX_CITY,
                        $row->MTX_ZONE,
                        $row->MTX_SUB_ZONE,
                        $row->MTX_NODE_NAME,
                        $row->MTX_NSSID,
                        $row->IP_VENDOR,
                        $row->rca_name,
                        $row->MTX_ALARM_START_DATE, // ✅ added
                        $row->MTX_ALARM_END_DATE,   // ✅ added
                        $hpsmOpen ? $hpsmOpen->format('Y-m-d H:i:s') : null,
                        $row->json_rcvd_time,
                        $sdCreated ? $sdCreated->format('Y-m-d H:i:s') : null,
                        $row->ClosedTime,
                        (int) $row->total_call_attempt,
                        (int) $row->total_call_received,
                        $callDurationFormatted,
                        $row->login_user_names,
                        $row->last_call_attempt_time,
                        $row->last_agent_pickup_time,
                    ]);
                }

                fclose($handle);
            }, $filename, $headers);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }


    // public function downloadShiftRawTtReport(Request $request)
    // {
    //     try {
    //         // Default / required: kal ki date (bina `date` diye bhi yesterday)
    //         $reportDateInput = trim((string) $request->get('date', ''));
    //         if ($reportDateInput === '') {
    //             $reportDateInput = Carbon::yesterday()->toDateString();
    //         }
    //         $reportDate = Carbon::parse($reportDateInput)->format('Y-m-d');
    //         $shiftInput = strtolower(trim((string) $request->get('shift', 'all')));

    //         $shiftMap = [
    //             '1' => 'shift_1',
    //             'shift1' => 'shift_1',
    //             'shift_1' => 'shift_1',
    //             'first' => 'shift_1',
    //             '2' => 'shift_2',
    //             'shift2' => 'shift_2',
    //             'shift_2' => 'shift_2',
    //             'second' => 'shift_2',
    //             '3' => 'shift_3',
    //             'shift3' => 'shift_3',
    //             'shift_3' => 'shift_3',
    //             'third' => 'shift_3',
    //             'all' => 'all',
    //         ];

    //         $shiftKey = $shiftMap[$shiftInput] ?? 'all';

    //         $startDateTime = Carbon::parse($reportDate . ' 08:00:00');
    //         $endDateTime = Carbon::parse($reportDate . ' 08:00:00')->addDay();

    //         if ($shiftKey === 'shift_1') {
    //             $startDateTime = Carbon::parse($reportDate . ' 08:00:00');
    //             $endDateTime = Carbon::parse($reportDate . ' 15:00:00');
    //         } elseif ($shiftKey === 'shift_2') {
    //             $startDateTime = Carbon::parse($reportDate . ' 15:00:00');
    //             $endDateTime = Carbon::parse($reportDate . ' 22:00:00');
    //         } elseif ($shiftKey === 'shift_3') {
    //             $startDateTime = Carbon::parse($reportDate . ' 22:00:00');
    //             $endDateTime = Carbon::parse($reportDate . ' 08:00:00')->addDay();
    //         }

    //         $rows = DB::table('mtx_tbl_nds_alarm as a')
    //             ->leftJoin('call_history as ch', 'ch.SDTT_ID', '=', 'a.MTX_UT_ID')
    //             ->leftJoin('user_master as u', 'ch.USER_ID', '=', 'u.USER_ID')
    //             ->whereRaw(
    //                 'COALESCE(a.CREATED_AT, a.CREATED_TIME) >= ? AND COALESCE(a.CREATED_AT, a.CREATED_TIME) < ?',
    //                 [$startDateTime->format('Y-m-d H:i:s'), $endDateTime->format('Y-m-d H:i:s')]
    //             )
    //             ->select(
    //                 'a.id',
    //                 'a.MTX_UT_ID',
    //                 'a.MTX_HPSM_TT',
    //                 'a.CURRENT_STATUS',
    //                 'a.MTX_SPAN_CIR_NAME',
    //                 'a.MTX_CITY',
    //                 'a.MTX_ZONE',
    //                 'a.MTX_SUB_ZONE',
    //                 'a.CATEGORY',
    //                 'a.Domain',
    //                 'a.MTX_NODE_NAME',
    //                 'a.MTX_NSSID',
    //                 'a.IP_VENDOR',
    //                 'a.rca_name',
    //                 'a.MTX_ALARM_START_DATE',
    //                 'a.MTX_ALARM_START_TIME',
    //                 'a.MTX_HPSM_TT_CREATION_DATE',
    //                 'a.MTX_HPSM_TT_CREATION_TIME',
    //                 'a.CREATED_AT',
    //                 'a.ClosedTime',
    //                 'a.json_rcvd_time',
    //                 DB::raw('COUNT(ch.call_history_id) as total_call_attempt'),
    //                 DB::raw("SUM(CASE WHEN UPPER(COALESCE(ch.event, '')) = 'CONNECTED' OR COALESCE(ch.call_duration, 0) > 0 THEN 1 ELSE 0 END) as total_call_received"),
    //                 DB::raw('GROUP_CONCAT(DISTINCT u.USER_NAME ORDER BY u.USER_NAME SEPARATOR ", ") as login_user_names'),
    //                 DB::raw('MAX(ch.created_at) as last_call_attempt_time'),
    //                 DB::raw('MAX(ch.agent_pickup_time) as last_agent_pickup_time')
    //             )
    //             ->groupBy(
    //                 'a.id',
    //                 'a.MTX_UT_ID',
    //                 'a.MTX_HPSM_TT',
    //                 'a.CURRENT_STATUS',
    //                 'a.MTX_SPAN_CIR_NAME',
    //                 'a.MTX_CITY',
    //                 'a.MTX_ZONE',
    //                 'a.MTX_SUB_ZONE',
    //                 'a.CATEGORY',
    //                 'a.Domain',
    //                 'a.MTX_NODE_NAME',
    //                 'a.MTX_NSSID',
    //                 'a.IP_VENDOR',
    //                 'a.rca_name',
    //                 'a.MTX_ALARM_START_DATE',
    //                 'a.MTX_ALARM_START_TIME',
    //                 'a.MTX_HPSM_TT_CREATION_DATE',
    //                 'a.MTX_HPSM_TT_CREATION_TIME',
    //                 'a.CREATED_AT',
    //                 'a.ClosedTime',
    //                 'a.json_rcvd_time'
    //             )
    //             ->orderByRaw('COALESCE(a.CREATED_AT, a.CREATED_TIME) ASC')
    //             ->get();

    //         $filename = 'shift_raw_tt_report_' . $reportDate . '_' . $shiftKey . '.csv';
    //         $headers = [
    //             'Content-Type' => 'text/csv; charset=UTF-8',
    //             'Content-Disposition' => 'attachment; filename="' . $filename . '"',
    //         ];

    //         $csvHeaders = [
    //             'Shift',
    //             'Alarm ID',
    //             'UT ID',
    //             'HPSM TT',
    //             'Current Status',
    //             'Category',
    //             'Domain',
    //             'Circle',
    //             'City',
    //             'Zone',
    //             'Sub Zone',
    //             'Node Name',
    //             'NSSID',
    //             'IP Vendor',
    //             'RCA Name',
    //             'HPSM Open Time',
    //             'JSON Received Time',
    //             'SD TT Created Time',
    //             'Closed Time',
    //             'Total Call Attempt',
    //             'Total Call Received',
    //             'Login User Name',
    //             'Last Call Attempt Time',
    //             'Last Agent Pickup Time',
    //         ];

    //         return response()->streamDownload(function () use ($rows, $csvHeaders) {
    //             $handle = fopen('php://output', 'w');
    //             fwrite($handle, "\xEF\xBB\xBF");
    //             fputcsv($handle, $csvHeaders);

    //             foreach ($rows as $row) {
    //                 $createdAt = !empty($row->CREATED_AT) ? Carbon::parse($row->CREATED_AT) : null;
    //                 $shiftLabel = '-';
    //                 if ($createdAt) {
    //                     $timeOnly = $createdAt->format('H:i:s');
    //                     if ($timeOnly >= '08:00:00' && $timeOnly < '15:00:00') {
    //                         $shiftLabel = 'Shift 1 (08:00-15:00)';
    //                     } elseif ($timeOnly >= '15:00:00' && $timeOnly < '22:00:00') {
    //                         $shiftLabel = 'Shift 2 (15:00-22:00)';
    //                     } else {
    //                         $shiftLabel = 'Shift 3 (22:00-08:00)';
    //                     }
    //                 }

    //                 $hpsmOpen = $this->parseDateAndTimeReport($row->MTX_HPSM_TT_CREATION_DATE, $row->MTX_HPSM_TT_CREATION_TIME);
    //                 $sdCreated = !empty($row->CREATED_AT) ? Carbon::parse($row->CREATED_AT) : null;

    //                 fputcsv($handle, [
    //                     $shiftLabel,
    //                     $row->id,
    //                     $row->MTX_UT_ID,
    //                     $row->MTX_HPSM_TT,
    //                     $row->CURRENT_STATUS,
    //                     $row->CATEGORY,
    //                     $row->Domain,
    //                     $row->MTX_SPAN_CIR_NAME,
    //                     $row->MTX_CITY,
    //                     $row->MTX_ZONE,
    //                     $row->MTX_SUB_ZONE,
    //                     $row->MTX_NODE_NAME,
    //                     $row->MTX_NSSID,
    //                     $row->IP_VENDOR,
    //                     $row->rca_name,
    //                     $hpsmOpen ? $hpsmOpen->format('Y-m-d H:i:s') : null,
    //                     $row->json_rcvd_time,
    //                     $sdCreated ? $sdCreated->format('Y-m-d H:i:s') : null,
    //                     $row->ClosedTime,
    //                     (int) $row->total_call_attempt,
    //                     (int) $row->total_call_received,
    //                     $row->login_user_names,
    //                     $row->last_call_attempt_time,
    //                     $row->last_agent_pickup_time,
    //                 ]);
    //             }

    //             fclose($handle);
    //         }, $filename, $headers);
    //     } catch (\Throwable $e) {
    //         return response()->json([
    //             'status' => false,
    //             'message' => $e->getMessage(),
    //         ], 500);
    //     }
    // }



    //ness hour report
    
    public function getNSSAlarmHourlyAPISummaryReport(Request $request)
    {
        try {
            $data = $this->buildNssSummaryDataReport($request);

            return response()->json([
                'status' => true,
                'message' => 'Success',
                'data' => $data,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function exportNSSAlarmHourlyAPISummaryReport(Request $request)
    {
        
        try {
            $yesterday = \Carbon\Carbon::yesterday()->toDateString();
           //$yesterday = Carbon::parse('2026-06-13')->toDateString();

            set_time_limit(0);
            ini_set('memory_limit', '1024M');

            // $summaryData = $this->buildBssNssSummaryDataReport($request);

            $request->merge([
                'start_date' => $yesterday,
                'end_date'   => $yesterday
            ]);

            $summaryData = $this->buildNssSummaryDataReport($request);
            //mail html body 
            $mailTable = '
                <h3 style="background:#17A2B8;color:#fff;padding:8px;text-align:center;">
                    NSS Hourly Summary Report<br> Date : ' . $yesterday . '
                </h3>

                <table border="1" cellpadding="5" cellspacing="0" width="100%" style="font-size:11px;border-collapse:collapse;">
                <tr style="background:#17A2B8;color:#fff;">
                    <th>Row Labels</th>
                    <th>Domain</th>
                    <th>Grand Total</th>';

            foreach ($summaryData['hourColumns'] as $hour) {
                $mailTable .= "<th>$hour</th>";
            }
            //$mailTable .= "<th>Grand Total</th>";
            $mailTable .= "</tr>";

            foreach ($summaryData['tableData'] as $row) {

                // ✅ Row total calculate
                $rowTotal = 0;

                // ✅ Row style (color)
                $rowStyle = '';

                if (in_array($row['Row Labels'], ['MTX-Total', 'BSS-Total', 'Grand Total'])) {
                    $rowStyle = "background:#e8f5e9;font-weight:bold;";
                }

              
                if ($row['Row Labels'] == 'If one TT takes 5 min to escalate') {
                    $rowStyle = "background:orange;";
                }

                if (in_array($row['Row Labels'], ['<=5 Min', '<=10 Min', '>10 Min'])) {
                    $rowStyle = "background:#e8f5e9;";
                }

                $rowTotal = 0;

                foreach ($summaryData['hourColumns'] as $hour) {
                    $rowTotal += ($row[$hour] ?? 0);
                }

                $mailTable .= "<tr style='$rowStyle'>";

                // ✅ Label
                $mailTable .= "<td>{$row['Row Labels']}</td>";

                // ✅ Domain logic (same as blade)
                $domain = 'MTX';

                if (in_array($row['Row Labels'], [
                    'MTX-Total',
                    'BSS-Total',
                    'Grand Total',
                    'Total Missing TT',
                    'If one TT takes 5 min to escalate',
                    'HUB',
                    'STRATEGIC',
                    'MTX',
                    '<=5 Min',
                    '<=10 Min',
                    '>10 Min'
                ])) {
                    $domain = '';
                } elseif (in_array($row['Row Labels'], [
                    'PAC fail (Common Alarm)',
                    'PAC Input fail',
                    'High Room Temperature',
                    'DG Fail To Start',
                    'Fire Alarm',
                    'UPS Mains Fail',
                    'Battery Voltage Low / LOW DC',
                    'UPS Rectifier Module Fail / UPS Inverter Fail',
                    'UPS Breaker / Fuse Fail',
                    'Load on UPS battery',
                    'UPS Low Battery',
                    'Intelisplit Input Fail',
                    'UCS Input fail',
                    'Node Down',
                    'MUX Communication Fail',
                    'PAC fail'
                ])) {
                    $domain = 'NSS';
                }

                $mailTable .= "<td>{$domain}</td>";
                $mailTable .= "<td style='font-weight:bold;'>$rowTotal</td>";
                // ✅ Hour values
                foreach ($summaryData['hourColumns'] as $hour) {

                    $val = $row[$hour] ?? 0;
                    $rowTotal += $val;

                    $style = "text-align:center;";

                    // 🔴 RED condition
                    if (
                        (
                            in_array($row['Row Labels'], ['MTX'])
                            && $val > 2
                        )
                        ||
                        (
                            in_array($row['Row Labels'], ['<=5 Min', '<=10 Min', '>10 Min'])
                            && $val > 0
                        )
                    ) {
                        $style .= "background:red;color:white;font-weight:bold;";
                    }

                    $mailTable .= "<td style='$style'>$val</td>";
                }

                // ✅ Grand total column
                // if (in_array($row['Row Labels'], ['<=5 min', '5-10 min', '>10 min'])) {
                //     $mailTable .= "<td></td>";
                // } else {
                //     $mailTable .= "<td style='font-weight:bold;'>$rowTotal</td>";
                // }

                $mailTable .= "</tr>";
            }

            $mailTable .= "</table>";
            //end



            $xml = '<?xml version="1.0" encoding="UTF-8"?>';
            $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';

            // ✅yesterday data
            $xml .= $this->NssBuildSummaryWorksheetXmlReport('Summary', $summaryData['tableData']);
            $detailRows = $this->buildNssDetailRowsReport($request);
            $xml .= $this->nssBuildDetailWorksheetXmlReport('Details', $detailRows);


            $xml .= '</Workbook>';

            // mail table

            //for new csv file
            $fileName = 'NSS_Summary.xls';
            $filePath = public_path('csvAttech/' . $fileName);

            $xmlWithBom = "\xEF\xBB\xBF" . $xml;

            // ✅ overwrite old file with fresh data
            file_put_contents($filePath, $xmlWithBom);

            // ✅ ensure latest file is written properly
            clearstatcache();
            usleep(500000); // 0.5 sec wait

            if (!file_exists($filePath) || filesize($filePath) === 0) {
                throw new \Exception("Excel file not ready: " . $filePath);
            }

            // ✅ retry logic to avoid old/blank attachment
            $filesReady = false;
            $maxRetries = 5;
            $retryCount = 0;

            while ($retryCount < $maxRetries && !$filesReady) {

                clearstatcache();

                if (file_exists($filePath)) {

                    $fileSize = filesize($filePath);

                    if ($fileSize > 0) {
                        $filesReady = true;
                    } else {
                        $retryCount++;
                        sleep(1);
                    }
                } else {
                    $retryCount++;
                    sleep(1);
                }
            }

            if (!$filesReady) {
                throw new \Exception("Excel file not generated properly.");
            }
            //end

            // ✅ Mail config
            //$to ="sneharajgure11@gmail.com,pranoti.bhore@cloudcatch.co";
            $to = "sneharajgure11@gmail.com,pranoti.bhore@cloudcatch.co,roshan.gawade@cloudcatch.co";
            $cc = "sneharajgure11@gmail.com";

            //  $to = "sneharajgure11@gmail.com,pranoti.bhore@cloudcatch.co";
            //  $cc = "sneharajgure11@gmail.com";
            $subject = "NSS Hourly Report";

            // ✅ Step 2: Final Mail
            $final_mail = "
            <html>
                <body style='font-family:Arial'>
                    $mailTable
                    <br><br>
                    Regards,<br>
                    MTX Team
                </body>
            </html>";

            // ✅ Step 3: Mail send
            $attachments = 'NSS_Summary.xls';

            CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $final_mail,
                $attachments
            );
            //end


        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    private function buildNssSummaryDataReport(Request $request): array
    {
        $startDate = $this->nssNormalizeDateInputReport($request->input('start_date')) ?? date('Y-m-d');
        $endDate   = $this->nssNormalizeDateInputReport($request->input('end_date')) ?? date('Y-m-d');

        $domain = $request->input('domain') ?? $request->input('Domain');
        $circle = $request->input('circle');
        $alarm = $request->input('alarm');
        $siteType = $request->input('site_type');
        $restoreMinutes = $request->input('restore_minutes');

        $hourColumns = [];
        for ($i = 1; $i <= 24; $i++) {
            $hourColumns[$i] = $i . 'hrs';
        }
        
     
        //mtx change
        $rcaMap = [
            'PAC FAIL (COMMON ALARM)' => 'PAC fail (Common Alarm)',

            'PAC INPUT FAIL' => 'PAC Input fail',

            'HIGH ROOM TEMPERATURE' => 'High Room Temperature',

            'DG FAIL TO START' => 'DG Fail To Start',

            'FIRE ALARM' => 'Fire Alarm',

            'UPS MAINS FAIL' => 'UPS Mains Fail',

            'BATTERY VOLTAGE LOW / LOW DC' => 'Battery Voltage Low / LOW DC',

            'UPS RECTIFIER MODULE FAIL / UPS INVERTER FAIL'
            => 'UPS Rectifier Module Fail / UPS Inverter Fail',

            'UPS BREAKER / FUSE FAIL'
            => 'UPS Breaker / Fuse Fail',

            'LOAD ON UPS BATTERY'
            => 'Load on UPS battery',

            'UPS LOW BATTERY'
            => 'UPS Low Battery',

            'INTELISPLIT INPUT FAIL'
            => 'Intelisplit Input Fail',

            'UCS INPUT FAIL'
            => 'UCS Input fail',

            'NODE DOWN'
            => 'Node Down',

            'MUX COMMUNICATION FAIL'
            => 'MUX Communication Fail',

            'PAC FAIL'
            => 'PAC fail'

        ];
        //mtx change
        $mtxRcas = [];


        $nssRcas = [

            'PAC fail (Common Alarm)',

            'PAC Input fail',

            'High Room Temperature',

            'DG Fail To Start',

            'Fire Alarm',

            'UPS Mains Fail',

            'Battery Voltage Low / LOW DC',

            'UPS Rectifier Module Fail / UPS Inverter Fail',

            'UPS Breaker / Fuse Fail',

            'Load on UPS battery',

            'UPS Low Battery',

            'Intelisplit Input Fail',

            'UCS Input fail',

            'Node Down',

            'MUX Communication Fail',

            'PAC fail'

        ];
        $query = $this->buildNssAlarmQueryReport(
            $startDate,
            $endDate,
            $domain,
            $circle,
            $alarm,
            $siteType,
            $restoreMinutes
        );

        $alarms = $query->get();

//         foreach ($alarms as $row) {

//     if (str_contains(strtoupper($row->rca_name), 'PAC')) {

//         dump(
//             '[' . $row->rca_name . ']'
//         );
//     }
// }

        $rcaHourly = [];
        foreach (array_merge($mtxRcas, $nssRcas) as $rcaLabel) {
            $rcaHourly[$rcaLabel] = array_fill(1, 24, 0);
        }

        $ttByHour = array_fill(1, 24, []);
        $allTts = [];


        foreach ($alarms as $row) {      

    $siteTypeVal = strtoupper(trim((string)($row->SITE_TYPE ?? '')));

    $rawRca = strtoupper(trim((string)$row->rca_name));

    if (!isset($rcaMap[$rawRca])) {
        continue;
    }

    $label = $rcaMap[$rawRca];

    $hour = ((int)$row->alarm_hour) + 1;

    if ($hour < 1 || $hour > 24) {
        continue;
    }

    $rcaHourly[$label][$hour] += 1;
        }
        $attemptedSet = [];
        if (!empty($allTts)) {
            $attemptedSet = DB::table('call_history')
                ->whereIn('HPSM_TT', array_keys($allTts))
                ->whereNotNull('call_id')
                ->distinct()
                ->pluck('HPSM_TT')
                ->flip()
                ->toArray();
        }

        $closedTT_5 = array_fill(1, 24, 0);
        $closedTT_10 = array_fill(1, 24, 0);
        $closedTT_gt10 = array_fill(1, 24, 0);

        foreach ($alarms as $row) {
            

            $siteTypeVal = strtoupper(trim((string)($row->SITE_TYPE ?? '')));

            if ($siteTypeVal !== 'MTX') {
                continue;
            }

            $rawRca = strtoupper(trim((string)$row->rca_name));

            // only BSS RCA
            if (!isset($rcaMap[$rawRca])) {
                continue;
            }

            $hour = ((int)$row->alarm_hour) + 1;


            if ($hour < 1 || $hour > 24) {
                continue;
            }

            if (empty($row->MTX_HPSM_TT)) {
                continue;
            }

            // only missing TT
            if (isset($attemptedSet[$row->MTX_HPSM_TT])) {
                continue;
            }

            $alarmCreated = !empty($row->alarm_created_at)
                ? Carbon::parse($row->alarm_created_at)
                : null;

            $sdClose = (!empty($row->ClosedTime) && $row->ClosedTime !== '0000-00-00 00:00:00')
                ? Carbon::parse($row->ClosedTime)
                : null;

            if ($alarmCreated && $sdClose) {

                $minutes = $alarmCreated->diffInMinutes($sdClose);

                if ($minutes <= 5) {
                    $closedTT_5[$hour]++;
                } elseif ($minutes <= 10) {
                    $closedTT_10[$hour]++;
                } else {
                    $closedTT_gt10[$hour]++;
                }
            }
        }


        $mtxTotal = array_fill(1, 24, 0);
        $nssTotal = array_fill(1, 24, 0);
        $grandTotal = array_fill(1, 24, 0);
        $missingTT = array_fill(1, 24, 0);

        //add mtx.hub,stargic
      

        //end

        foreach (array_keys($hourColumns) as $h) {
            foreach ($mtxRcas as $r) {
                $mtxTotal[$h] += $rcaHourly[$r][$h];
            }
            foreach ($nssRcas as $r) {
                $nssTotal[$h] += $rcaHourly[$r][$h];
            }
            $grandTotal[$h] = $nssTotal[$h];

            $totalTtHour = count($ttByHour[$h]);
            $attemptedTtHour = 0;
            foreach (array_keys($ttByHour[$h]) as $tt) {
                if (isset($attemptedSet[$tt])) {
                    $attemptedTtHour++;
                }
            }
            $missingTT[$h] = max($totalTtHour - $attemptedTtHour, 0);

       
        }

        $tableData = [];
    
        foreach ($nssRcas as $rca) {
            $row = ['Row Labels' => $rca, 'Domain' => 'NSS'];
            foreach ($hourColumns as $h => $hourLabel) {
                $row[$hourLabel] = $rcaHourly[$rca][$h];
            }
            $tableData[] = $row;
        }

        // $row = ['Row Labels' => 'BSS-Total', 'Domain' => 'BSS-Total'];
        // foreach ($hourColumns as $h => $hourLabel) {
        //     $row[$hourLabel] = $bssTotal[$h];
        // }
        // $tableData[] = $row;

        $row = ['Row Labels' => 'Grand Total', 'Domain' => ''];
        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $grandTotal[$h];
        }
        $tableData[] = $row;

        $row = ['Row Labels' => 'Total Missing TT', 'Domain' => ''];
        foreach ($hourColumns as $h => $hourLabel) {
            
            $row[$hourLabel] = $missingTT[$h];
        }
        $tableData[] = $row;

        // Missing TT - STRATEGIC
    
        $row = ['Row Labels' => 'If one TT takes 5 min to escalate', 'Domain' => ''];

        // foreach ($hourColumns as $h => $hourLabel) {
        //     $row[$hourLabel] = $grandTotal[$h] * 5;
        // }
        // $tableData[] = $row;



        // Closed TT <=5 min
        $row = ['Row Labels' => '<=5 Min', 'Domain' => ' '];
        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $closedTT_5[$h];
        }
        $tableData[] = $row;

        // Closed TT <=10 min
        $row = ['Row Labels' => '<=10 Min', 'Domain' => ' '];

        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $closedTT_10[$h];
        }
        $tableData[] = $row;


        // Closed TT >10 min ✅ ADD THIS
        $row = ['Row Labels' => '>10 Min', 'Domain' => ' '];
        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $closedTT_gt10[$h];
        }
        $tableData[] = $row;

        // If one TT takes 5 min to escalate
        $row = ['Row Labels' => 'If one TT takes 5 min to escalate', 'Domain' => ''];
        foreach ($hourColumns as $h => $hourLabel) {
            $row[$hourLabel] = $grandTotal[$h] * 5;
        }
        $tableData[] = $row;



        // foreach ($hourColumns as $h => $hourLabel) {
        //     $row[$hourLabel] = $grandTotal[$h] * 5;
        // }
        // $tableData[] = $row;

        return [
            'tableData' => $tableData,
            'hourColumns' => $hourColumns,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'domain' => $domain,
                'circle' => $circle,
                'alarm' => $alarm,
                'site_type' => $siteType,
                'restore_minutes' => $restoreMinutes,
            ],
        ];
    }
    

    private function buildNssAlarmQueryReport(
        string $startDate,
        string $endDate,
        $domain,
        $circle,
        $alarm,
        $siteType,
        $restoreMinutes
    ) {
        $query = DB::table('mtx_tbl_nds_alarm as a')
            ->leftJoin(
                DB::raw('(
                    SELECT NSS_ID, Node_Name, MAX(SITE_TYPE) as SITE_TYPE, MAX(Site_Name) as Site_Name
                    FROM tbl_esclation_matrix
                    WHERE SITE_TYPE IS NOT NULL AND SITE_TYPE != ""
                    GROUP BY NSS_ID, Node_Name
                ) em'),
                function ($join) {
                    // BSS generally maps on NSS_ID, NSS/MTX can map on Node_Name too.
                    $join->on(DB::raw('UPPER(TRIM(a.MTX_NSSID))'), '=', DB::raw('UPPER(TRIM(em.NSS_ID))'))
                        ->orOn(DB::raw('UPPER(TRIM(a.MTX_NODE_NAME))'), '=', DB::raw('UPPER(TRIM(em.Node_Name))'));
                }
            )
            ->select(
                'a.id',
                'a.MTX_HPSM_TT',
                DB::raw('UPPER(TRIM(a.rca_name)) as rca_name'),
                'a.CATEGORY',
                DB::raw('HOUR(COALESCE(a.CREATED_AT, a.CREATED_TIME)) as alarm_hour'),
                DB::raw('COALESCE(a.CREATED_AT, a.CREATED_TIME) as alarm_created_at'),
                'em.SITE_TYPE',
                DB::raw('COALESCE(em.Site_Name, "") as Site_Name'),
                'a.MTX_SPAN_CIR_NAME',
                'a.MTX_NODE_NAME',
                'a.MTX_NSSID',
                'a.IP_VENDOR',
                'a.RCA',
                'a.MTX_ALARM_START_DATE',
                'a.MTX_ALARM_START_TIME',
                'a.MTX_ALARM_END_DATE',
                'a.MTX_ALARM_END_TIME',
                'a.MTX_HPSM_TT_CREATION_DATE',
                'a.ClosedTime',
                'a.MTX_MTTR',
                DB::raw('COALESCE(a.CREATED_AT, a.CREATED_TIME) as alarm_datetime')
            )
            ->whereIn('a.CURRENT_STATUS', ['OPEN', 'CLOSE'])
            ->whereNotNull('a.MTX_HPSM_TT')
            ->whereBetween(DB::raw('DATE(COALESCE(a.CREATED_AT, a.CREATED_TIME))'), [$startDate, $endDate])
            ->where('a.IS_BUNCH_TT', 'NO');

             
      
        $query->where('a.CATEGORY', 'NSS');

        if (!empty($circle)) {
            $circles = is_array($circle) ? $circle : explode(',', (string)$circle);
            $query->whereIn('a.MTX_SPAN_CIR_NAME', $circles);
        }

        if (!empty($alarm)) {
            $alarms = is_array($alarm) ? $alarm : explode(',', (string)$alarm);
            $alarms = array_map(function ($v) {
                return strtoupper(trim($v));
            }, $alarms);
            $query->whereIn(DB::raw('UPPER(TRIM(a.rca_name))'), $alarms);
        }

        if (!empty($siteType)) {
            $types = is_array($siteType) ? $siteType : explode(',', (string)$siteType);
            $query->where(function ($q) use ($types) {
                foreach ($types as $type) {
                    $q->orWhere(DB::raw('LOWER(em.SITE_TYPE)'), 'LIKE', '%' . strtolower(trim($type)) . '%');
                }
            });
        }

        // Force only MTX site type
        //$query->whereRaw("UPPER(TRIM(em.SITE_TYPE)) = 'MTX'");

        if (!empty($restoreMinutes)) {
            $query->whereRaw("
                TIMESTAMPDIFF(
                    MINUTE,
                    CONCAT(a.MTX_ALARM_START_DATE,' ',a.MTX_ALARM_START_TIME),
                    CONCAT(a.MTX_ALARM_END_DATE,' ',a.MTX_ALARM_END_TIME)
                ) <= ?
            ", [(int)$restoreMinutes]);
        }

        $query->where(function ($q) {


            $q->orWhere(function ($sub) {
                $sub->whereIn(DB::raw('UPPER(TRIM(a.rca_name))'), [
                    'PAC FAIL (COMMON ALARM)',
                    'PAC INPUT FAIL',
                    'HIGH ROOM TEMPERATURE',
                    'DG FAIL TO START',
                    'FIRE ALARM',
                    'UPS MAINS FAIL',
                    'BATTERY VOLTAGE LOW / LOW DC',
                    'UPS RECTIFIER MODULE FAIL / UPS INVERTER FAIL',
                    'UPS BREAKER / FUSE FAIL',
                    'LOAD ON UPS BATTERY',
                    'UPS LOW BATTERY',
                    'INTELISPLIT INPUT FAIL',
                    'UCS INPUT FAIL',
                    'NODE DOWN',
                    'MUX COMMUNICATION FAIL',
                    'PAC FAIL'
                ]);
            });
        });


        return $query;
    }

    private function nssNormalizeDateInputReport($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }

        try {
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $value)) {
                return Carbon::createFromFormat('d-m-Y', $value)->format('Y-m-d');
            }

            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function NssparseDateAndTimeReport($dateValue, $timeValue): ?Carbon
    {
        if (empty($dateValue) && empty($timeValue)) {
            return null;
        }

        $dateValue = trim((string)$dateValue);
        $timeValue = trim((string)$timeValue);

        if ($dateValue === '' && $timeValue !== '') {
            try {
                return Carbon::parse($timeValue);
            } catch (\Throwable $e) {
                return null;
            }
        }

        // If date already includes time, parse date part directly.
        if ($dateValue !== '' && preg_match('/\d{2}:\d{2}(:\d{2})?/', $dateValue)) {
            try {
                return Carbon::parse($dateValue);
            } catch (\Throwable $e) {
                return null;
            }
        }

        $combined = trim($dateValue . ' ' . $timeValue);

        try {
            return Carbon::parse($combined);
        } catch (\Throwable $e) {
            try {
                return $dateValue !== '' ? Carbon::parse($dateValue) : null;
            } catch (\Throwable $e2) {
                return null;
            }
        }
    }

    private function NssbuildSummaryWorksheetXmlReport(string $sheetName, array $tableData): string
    {
        $safeSheetName = preg_replace('/[\\\\\\/\\*\\?\\:\\[\\]]/', '-', $sheetName);
        $xml = '<Worksheet ss:Name="' . htmlspecialchars(substr($safeSheetName, 0, 31)) . '"><Table>';

        if (empty($tableData)) {
            $xml .= '</Table></Worksheet>';
            return $xml;
        }

        $headers = array_keys(reset($tableData));
        $xml .= '<Row>';
        foreach ($headers as $header) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($header) . '</Data></Cell>';
        }
        $xml .= '<Cell><Data ss:Type="String">Grand Total</Data></Cell>';
        $xml .= '</Row>';

        foreach ($tableData as $row) {
            $xml .= '<Row>';
            $sum = 0;
            foreach ($row as $key => $value) {
                $type = is_numeric($value) ? 'Number' : 'String';
                if ($key !== 'Row Labels' && $key !== 'Domain') {
                    $sum += (int)$value;
                }
                $xml .= '<Cell><Data ss:Type="' . $type . '">' . htmlspecialchars((string)$value) . '</Data></Cell>';
            }
            $xml .= '<Cell><Data ss:Type="Number">' . $sum . '</Data></Cell>';
            $xml .= '</Row>';
        }

        $xml .= '</Table></Worksheet>';
        return $xml;
    }

    private function buildNssDetailRowsReport(Request $request, $date = null): array
    {
        if ($date) {
            $request->merge([
                'start_date' => $date,
                'end_date'   => $date
            ]);
        }

        $summaryData = $this->buildNssSummaryDataReport($request);
        $filters = $summaryData['filters'];

        $rows = $this->buildNssAlarmQueryReport(
            $filters['start_date'],
            $filters['end_date'],
            $filters['domain'],
            $filters['circle'],
            $filters['alarm'],
            $filters['site_type'],
            $filters['restore_minutes']
        )
            ->where('a.CATEGORY', 'NSS')
            ->orderBy('a.id')
            ->get();

        $tts = [];
        foreach ($rows as $row) {
            if (!empty($row->MTX_HPSM_TT)) {
                $tts[$row->MTX_HPSM_TT] = true;
            }
        }

        $callHistory = [];
        if (!empty($tts)) {
            $callHistory = DB::table('call_history as ch')
                ->leftJoin('user_master as u', 'ch.USER_ID', '=', 'u.USER_ID')
                ->whereIn('ch.HPSM_TT', array_keys($tts))
                ->orderBy('ch.created_at', 'asc')
                ->select(
                    'ch.HPSM_TT',
                    'ch.call_id',
                    'ch.call_duration',
                    'ch.person_level',
                    'ch.just_spoke_level',
                    'ch.just_spoke_reason',
                    'ch.created_at',
                    'u.FULL_NAME as user_name'
                )
                ->get()
                ->groupBy('HPSM_TT')
                ->toArray();
        }

        $detailRows = [];
        foreach ($rows as $row) {
            $calls = collect($callHistory[$row->MTX_HPSM_TT] ?? []);
            $totalAttempt = $calls->whereNotNull('call_id')->count();
            $totalAnswered = $calls->filter(function ($c) {
                return !empty($c->call_id) && (int)$c->call_duration > 0;
            })->count();

            $persons = array_fill(1, 12, '-');
            $validLevels = [];

            $alarmCreated = !empty($row->alarm_created_at) ? Carbon::parse($row->alarm_created_at) : null;
            $dtStart = $this->NssparseDateAndTimeReport($row->MTX_ALARM_START_DATE ?? null, $row->MTX_ALARM_START_TIME ?? null);
            $dtEnd = $this->NssparseDateAndTimeReport($row->MTX_ALARM_END_DATE ?? null, $row->MTX_ALARM_END_TIME ?? null);
            $hpsmStart = !empty($row->MTX_HPSM_TT_CREATION_DATE) ? Carbon::parse($row->MTX_HPSM_TT_CREATION_DATE) : null;
            $sdClose = (!empty($row->ClosedTime) && $row->ClosedTime !== '0000-00-00 00:00:00')
                ? Carbon::parse($row->ClosedTime)
                : null;

            foreach ($calls as $call) {
                if (!empty($call->person_level) && preg_match('/L(\d+)/', $call->person_level, $m)) {
                    $lvl = (int)$m[1];
                    if ($lvl >= 1 && $lvl <= 12) {
                        $persons[$lvl] = 'Yes';
                    }
                    if ($alarmCreated && !empty($call->created_at) && $alarmCreated->diffInMinutes(Carbon::parse($call->created_at)) <= 20) {
                        $validLevels[$lvl] = true;
                    }
                }
            }

            $siteType = strtoupper(trim((string)($row->SITE_TYPE ?? '')));
            $requiredLevels = in_array($siteType, ['MTX', 'STRATEGIC'], true) ? range(1, 12) : range(1, 5);
            $slaStatus = empty(array_diff($requiredLevels, array_keys($validLevels))) ? 'Within SLA' : 'Out of SLA';

            $firstCall = $calls->first();
            $lastCall = $calls->last();
            $durationSD = ($alarmCreated && $sdClose) ? $alarmCreated->diff($sdClose)->format('%hh %im %ss') : '-';
            $durationDT = ($dtStart && $dtEnd) ? $dtStart->diff($dtEnd)->format('%hh %im %ss') : '-';
            $durationTT = ($dtStart && $hpsmStart) ? $dtStart->diff($hpsmStart)->format('%hh %im %ss') : '-';
            $ccMtr = ($alarmCreated && $sdClose) ? gmdate('H\h i\m', $sdClose->diffInSeconds($alarmCreated)) : '-';

            $detailRows[] = [
                $row->CATEGORY ?? '',
                $row->MTX_HPSM_TT ?? '',
                $row->MTX_SPAN_CIR_NAME ?? '',
                $row->MTX_NODE_NAME ?? '',
                $row->MTX_NSSID ?? '',
                $row->rca_name ?? '',
                $row->SITE_TYPE ?? '',
                $row->Site_Name ?? '',
                $row->IP_VENDOR ?? '',
                $row->RCA ?? '',
                $dtStart ? $dtStart->format('d-M H:i') : '-',
                $hpsmStart ? $hpsmStart->format('d-M H:i') : '-',
                $alarmCreated ? $alarmCreated->format('d-M H:i') : '-',
                $dtEnd ? $dtEnd->format('d-M H:i') : '-',
                $sdClose ? $sdClose->format('d-M H:i') : '-',
                $durationSD,
                $durationDT,
                $durationTT,
                $slaStatus,
                $ccMtr,
                $row->MTX_MTTR ?? '-',
                $totalAttempt,
                $totalAnswered,
                $persons[1],
                $persons[2],
                $persons[3],
                $persons[4],
                $persons[5],
                $persons[6],
                $persons[7],
                $persons[8],
                $persons[9],
                $persons[10],
                $persons[11],
                $persons[12],
                $firstCall->just_spoke_level ?? '-',
                $firstCall->just_spoke_reason ?? '-',
                !empty($lastCall->created_at) ? Carbon::parse($lastCall->created_at)->format('Y-m-d H:i:s') : '-',
                $firstCall->user_name ?? '-',
            ];
        }

        return $detailRows;
    }

    private function nssBuildDetailWorksheetXmlReport(string $sheetName, array $rows): string
    {
        $headers = [
            'Category',
            'HPSM_TT',
            'Circle',
            'Node Name',
            'NSSID',
            'RCA Name',
            'Site Type',
            'Site Name',
            'IP Vendor',
            'RCS SMS',
            'Alarm Start Time',
            'HPSMTT TT Start Time',
            'SD Creation Time',
            'DT End Time',
            'SD Closure Time',
            'Duration ( SD Creation Time - SD Closure Time)',
            'Duration ( DT End time - DT Start Time)',
            'Duration ( DT Start Time - HPSM TT Start Time)',
            'SLA Status',
            'CC MTR',
            'HPSM MTR',
            'Total Attempt Call',
            'Total Answered Call',
            'PERSON1',
            'PERSON2',
            'PERSON3',
            'PERSON4',
            'PERSON5',
            'PERSON6',
            'PERSON7',
            'PERSON8',
            'PERSON9',
            'PERSON10',
            'PERSON11',
            'PERSON12',
            'Just Spoke Level',
            'Just Spoke Reason',
            'Last Call Attempted',
            'Login',
        ];

        $safeSheetName = preg_replace('/[\\\\\\/\\*\\?\\:\\[\\]]/', '-', $sheetName);
        $xml = '<Worksheet ss:Name="' . htmlspecialchars(substr($safeSheetName, 0, 31)) . '"><Table>';
        $xml .= '<Row>';
        foreach ($headers as $header) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($header) . '</Data></Cell>';
        }
        $xml .= '</Row>';

        foreach ($rows as $row) {
            $xml .= '<Row>';
            foreach ($row as $value) {
                $type = is_numeric($value) ? 'Number' : 'String';
                $xml .= '<Cell><Data ss:Type="' . $type . '">' . htmlspecialchars((string)$value) . '</Data></Cell>';
            }
            $xml .= '</Row>';
        }

        $xml .= '</Table></Worksheet>';
        return $xml;
    }




    //end





}

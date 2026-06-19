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




class TestReportController extends Controller
{
    use CommonTrait;

    public function __construct()
    {
        $this->commonController = new CommonController;
        ini_set("memory_limit", "-1");
    }

    // Export to Excel (XML Spreadsheet)
    public function getCircleAutoMailDaily()
    {
        $sheet1Data = $this->getCircleDailyDetails();
        $sheet2Data = $this->getCircleMonthlyDetails();
        $sheet3Data = $this->getTop10CircleAlarm();
        $sheet4Data = $this->sleepingSiteLast30DaysReport();
        $sheet5Data = $this->getHPSMTTCallHistory();

        // Excel XML header
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
            xmlns:o="urn:schemas-microsoft-com:office:office"
            xmlns:x="urn:schemas-microsoft-com:office:excel"
            xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";

        // -------- Sheet 1: D-1 --------
        $xml .= '<Worksheet ss:Name="D-1"><Table>';
        $xml .= '<Row>';
        foreach ($sheet1Data['columns'] as $col) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($col) . '</Data></Cell>';
        }
        $xml .= '</Row>';
        foreach ($sheet1Data['rows'] as $row) {
            $xml .= '<Row>';
            foreach ($sheet1Data['columns'] as $col) {
                $val = $row[$col] ?? '';
                $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($val) . '</Data></Cell>';
            }
            $xml .= '</Row>';
        }
        $xml .= '</Table></Worksheet>';

        // -------- Sheet 2: Whole Month --------
        $xml .= '<Worksheet ss:Name="Whole Month"><Table>';
        $xml .= '<Row>';
        foreach ($sheet2Data['columns'] as $col) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($col) . '</Data></Cell>';
        }
        $xml .= '</Row>';
        foreach ($sheet2Data['rows'] as $row) {
            $xml .= '<Row>';
            foreach ($sheet2Data['columns'] as $col) {
                $val = $row[$col] ?? '';
                $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($val) . '</Data></Cell>';
            }
            $xml .= '</Row>';
        }
        $xml .= '</Table></Worksheet>';

        // -------- Sheet 3: Top 10 --------
        $xml .= '<Worksheet ss:Name="Top 10 Nodes - Whole Month"><Table>';
        $xml .= '<Row>';
        foreach ($sheet3Data['columns'] as $col) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($col) . '</Data></Cell>';
        }
        $xml .= '</Row>';
        foreach ($sheet3Data['rows'] as $row) {
            $xml .= '<Row>';
            foreach ($sheet3Data['columns'] as $col) {
                $val = $row[$col] ?? '';
                $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($val) . '</Data></Cell>';
            }
            $xml .= '</Row>';
        }
        $xml .= '</Table></Worksheet>';

        // -------- Sheet 4: Sleeping sites --------
        $xml .= '<Worksheet ss:Name="Sleeping sites for last 30 days"><Table>';
        $xml .= '<Row>';
        foreach ($sheet4Data['columns'] as $col) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($col) . '</Data></Cell>';
        }
        $xml .= '</Row>';
        foreach ($sheet4Data['rows'] as $row) {
            $xml .= '<Row>';
            foreach ($sheet4Data['columns'] as $col) {
                $val = $row[$col] ?? '';
                $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($val) . '</Data></Cell>';
            }
            $xml .= '</Row>';
        }
        $xml .= '</Table></Worksheet>';

        // -------- Sheet 5: Calling History --------
        $xml .= '<Worksheet ss:Name="Calling History"><Table>';
        $xml .= '<Row>';
        foreach ($sheet5Data['columns'] as $col) {
            $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($col) . '</Data></Cell>';
        }
        $xml .= '</Row>';
        foreach ($sheet5Data['rows'] as $row) {
            $xml .= '<Row>';
            foreach ($sheet5Data['columns'] as $col) {
                $val = $row[$col] ?? '';
                $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($val) . '</Data></Cell>';
            }
            $xml .= '</Row>';
        }
        $xml .= '</Table></Worksheet>';

        // ✅ Closing Workbook
        $xml .= '</Workbook>';

        // Ensure directory
        $directory = public_path('csvAttech');
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $fileName = 'Circle_Automail_Daily_' . date('Y-m-d') . '.xls';
        $filePath = $directory . DIRECTORY_SEPARATOR . $fileName;

        // Add UTF-8 BOM for Excel compatibility
        $xmlWithBom = "\xEF\xBB\xBF" . $xml;

        file_put_contents($filePath, $xmlWithBom);

        $subject = "Circle Automail Daily Report " . date('d M Y');
        $to = "aakruti.bhutkar@cloudcatch.co, prakash.kumar@cloudcatch.co, roshan.gawade@cloudcatch.co";
        $cc = "aakruti.bhutkar@cloudcatch.co";
        $mail_content = "
        Dear Team,<br><br>
        Please find attached the Circle Automail Daily Report.<br><br>
        The report includes:<br>
        1. D-1 Circle-wise data<br>
        2. Monthly Circle-wise summary<br>
        3. Top 10 Nodes – Whole Month<br>
        4. Sleeping Sites (last 30 days)<br>
        5. Calling History<br><br>
        Regards,<br>
        CloudCatch Automail System
        ";


        $response = CustomHelpers::sendMailWithFileAttach(
            $to,
            $cc,
            $subject,
            $mail_content,
            $fileName
        );


        // also allow download if opened in browser
        return response($mail_content);
    }

    public function getSingleSheetCircle(Request $request)
    {

        try {

            $this->getCircleDailyDetails();

            $subject = "Circle Automail Daily";
            $to = "aakruti.bhutkar@cloudcatch.co";
            $cc = "aakruti.bhutkar@cloudcatch.co";
            $mail_content = "Hey Cloud Catch";

            $response = CustomHelpers::sendMailWithFileAttach(
                $to,
                $cc,
                $subject,
                $mail_content,
                'Circle Automail Daily ' . date('Y-m-d') . '.csv'
            );


            return response($mail_content);
        } catch (\Throwable $th) {

            \Log::error('Error while sending circle automail CSV: ' . $th->getMessage(), [
                'file' => $th->getFile(),
                'line' => $th->getLine(),
                'trace' => $th->getTraceAsString()
            ]);
        }
    }

    public function getCircleDailyDetails()
    {
        $yesterday = Carbon::yesterday()->toDateString();
        $mtx_alarm = MTX_Alarm::select(
            'mtx_tbl_nds_alarm.rca_name',
            'mtx_tbl_nds_alarm.MTX_NSSID',
            'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
            'tbl_esclation_matrix.site_type',
            DB::raw('count(*) as total')
        )
            ->join('tbl_esclation_matrix', 'mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
            ->where('mtx_tbl_nds_alarm.Domain', 'BSS')
            ->whereNotNull('mtx_tbl_nds_alarm.rca_name')
            ->whereNotNull('mtx_tbl_nds_alarm.MTX_NSSID')
            ->whereDate('mtx_tbl_nds_alarm.CREATED_AT', $yesterday)
            ->groupBy(
                'mtx_tbl_nds_alarm.rca_name',
                'mtx_tbl_nds_alarm.MTX_NSSID',
                'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                'tbl_esclation_matrix.site_type'
            )
            ->get();

        $rcaNames = [
            'RCA: AC_FAIL',
            'RCA: HIGH_ROOM_TEMPERATURE',
            'RCA: SITE_ON_BATTERY',
            'RCA: LOW_BATTERY',
            'RCA: DG_FAIL_TO_START',
            'RCA: FIRE_AND_SMOKE',
            'RCA: RECTIFIER_FAIL'
        ];

        $alarmCountData = [];
        foreach ($mtx_alarm as $value) {
            $alarmCountData[$value->MTX_NSSID]['MTX_NSSID'] = $value->MTX_NSSID;
            $alarmCountData[$value->MTX_NSSID]['MTX_SPAN_CIR_NAME'] = $value->MTX_SPAN_CIR_NAME;
            $alarmCountData[$value->MTX_NSSID]['site_type'] = $value->site_type;
            $alarmCountData[$value->MTX_NSSID][$value->rca_name] = $value->total;
        }

        $result = [];
        $srNo = 1;
        foreach ($alarmCountData as $nssid => $data) {
            $row = ['NSSID' => $nssid, 'Circle' => $data['MTX_SPAN_CIR_NAME'], 'Site Type' => $data['site_type']];
            $total = 0;
            foreach ($rcaNames as $rca) {
                $row[$rca] = $data[$rca] ?? 0;
                $total += $row[$rca];
            }
            $row['Total Count'] = $total;
            $result[] = $row;
        }

        return [
            'columns' => array_merge(['NSSID', 'Circle', 'Site Type'], $rcaNames, ['Total Count']),
            'rows'    => $result
        ];
    }

    public function getCircleMonthlyDetails()
    {
        $startOfMonth = Carbon::now()->startOfMonth()->toDateString();
        $endOfMonth   = Carbon::now()->endOfMonth()->toDateString();
        $mtx_alarm = MTX_Alarm::select(
            'mtx_tbl_nds_alarm.rca_name',
            'mtx_tbl_nds_alarm.MTX_NSSID',
            'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
            'tbl_esclation_matrix.site_type',
            DB::raw('count(*) as total')
        )
            ->join('tbl_esclation_matrix', 'mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
            ->where('mtx_tbl_nds_alarm.Domain', 'BSS')
            ->whereNotNull('mtx_tbl_nds_alarm.rca_name')
            ->whereNotNull('mtx_tbl_nds_alarm.MTX_NSSID')
            ->whereBetween('mtx_tbl_nds_alarm.CREATED_AT', [$startOfMonth, $endOfMonth])
            ->groupBy(
                'mtx_tbl_nds_alarm.rca_name',
                'mtx_tbl_nds_alarm.MTX_NSSID',
                'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                'tbl_esclation_matrix.site_type'
            )
            ->get();

        $rcaNames = [
            'RCA: AC_FAIL',
            'RCA: HIGH_ROOM_TEMPERATURE',
            'RCA: SITE_ON_BATTERY',
            'RCA: LOW_BATTERY',
            'RCA: DG_FAIL_TO_START',
            'RCA: FIRE_AND_SMOKE',
            'RCA: RECTIFIER_FAIL'
        ];

        $alarmCountData = [];
        foreach ($mtx_alarm as $value) {
            $alarmCountData[$value->MTX_NSSID]['MTX_NSSID'] = $value->MTX_NSSID;
            $alarmCountData[$value->MTX_NSSID]['MTX_SPAN_CIR_NAME'] = $value->MTX_SPAN_CIR_NAME;
            $alarmCountData[$value->MTX_NSSID]['site_type'] = $value->site_type;
            $alarmCountData[$value->MTX_NSSID][$value->rca_name] = $value->total;
        }

        $result = [];
        $srNo = 1;
        foreach ($alarmCountData as $nssid => $data) {
            $row = ['NSSID' => $nssid, 'Circle' => $data['MTX_SPAN_CIR_NAME'], 'Site Type' => $data['site_type']];
            $total = 0;
            foreach ($rcaNames as $rca) {
                $row[$rca] = $data[$rca] ?? 0;
                $total += $row[$rca];
            }
            $row['Total Count'] = $total;
            $result[] = $row;
        }

        return [
            'columns' => array_merge(['NSSID', 'Circle', 'Site Type'], $rcaNames, ['Total Count']),
            'rows'    => $result
        ];
    }

    public function getTop10CircleAlarm()
    {
        $startOfMonth = Carbon::now()->startOfMonth()->toDateString();
        $endOfMonth   = Carbon::now()->endOfMonth()->toDateString();

        $mtx_alarm = MTX_Alarm::select(
            'mtx_tbl_nds_alarm.rca_name',
            'mtx_tbl_nds_alarm.MTX_NSSID',
            'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
            'tbl_esclation_matrix.site_type',
            DB::raw('count(*) as total')
        )
            ->join('tbl_esclation_matrix', 'mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
            ->where('mtx_tbl_nds_alarm.Domain', 'BSS')
            ->whereNotNull('mtx_tbl_nds_alarm.rca_name')
            ->whereNotNull('mtx_tbl_nds_alarm.MTX_NSSID')
            ->whereBetween('mtx_tbl_nds_alarm.CREATED_AT', [$startOfMonth, $endOfMonth])
            ->groupBy(
                'mtx_tbl_nds_alarm.rca_name',
                'mtx_tbl_nds_alarm.MTX_NSSID',
                'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                'tbl_esclation_matrix.site_type'
            )
            ->get();

        $rcaNames = [
            'RCA: AC_FAIL',
            'RCA: HIGH_ROOM_TEMPERATURE',
            'RCA: SITE_ON_BATTERY',
            'RCA: LOW_BATTERY',
            'RCA: DG_FAIL_TO_START',
            'RCA: FIRE_AND_SMOKE',
            'RCA: RECTIFIER_FAIL'
        ];

        $alarmCountData = [];
        foreach ($mtx_alarm as $value) {
            $alarmCountData[$value->MTX_NSSID]['MTX_NSSID'] = $value->MTX_NSSID;
            $alarmCountData[$value->MTX_NSSID]['MTX_SPAN_CIR_NAME'] = $value->MTX_SPAN_CIR_NAME;
            $alarmCountData[$value->MTX_NSSID]['site_type'] = $value->site_type;
            $alarmCountData[$value->MTX_NSSID][$value->rca_name] = $value->total;
        }

        $result = [];
        $srNo = 1;
        foreach ($alarmCountData as $nssid => $data) {
            $row = [
                'NSSID' => $nssid,
                'Circle' => $data['MTX_SPAN_CIR_NAME'],
                'Site Type' => $data['site_type']
            ];
            $total = 0;
            foreach ($rcaNames as $rca) {
                $row[$rca] = $data[$rca] ?? 0;
                $total += $row[$rca];
            }
            $row['Total Count'] = $total;
            $result[] = $row;
        }

        // 🔹 Sort by Total Count (descending)
        usort($result, function ($a, $b) {
            return $b['Total Count'] <=> $a['Total Count'];
        });

        // 🔹 Get only Top 10
        $top10 = array_slice($result, 0, 10);

        return [
            'columns' => array_merge(['NSSID', 'Circle', 'Site Type'], $rcaNames, ['Total Count']),
            'rows'    => $top10
        ];
    }

    public function sleepingSiteLast30DaysReport()
    {
        try {
            // ----------- [START] NSSIDs without alarms ---------- //
            $NSSIDStartDate = now()->subDays(30)->toDateString();
            $NSSIDEndDate   = now()->toDateString();

            // All NSSID list
            $allNssids = DB::table('tbl_esclation_matrix')
                ->whereNotNull('NSS_ID')
                ->distinct()
                ->pluck('NSS_ID');

            // NSSID that had alarms in last X days
            $nssidsWithAlarms = DB::table('mtx_tbl_nds_alarm')
                ->whereNotNull('MTX_NSSID')
                ->whereBetween(DB::raw('DATE(CREATED_AT)'), [$NSSIDStartDate, $NSSIDEndDate])
                ->distinct()
                ->pluck('MTX_NSSID');

            // NSSID without alarms
            $nssidsWithoutAlarms = $allNssids->diff($nssidsWithAlarms);

            // Get their details
            $NSSIDRows = DB::table('tbl_esclation_matrix')
                ->whereIn('NSS_ID', $nssidsWithoutAlarms)
                ->select(
                    'NSS_ID as NSSID',
                    'Owner_Circle as Circle',
                    'SITE_TYPE as Site_Type',
                    'Site_Name as Site_Name',
                    'city'
                )
                ->orderBy('Circle', 'ASC')
                ->get();

            $countOfRecords = $NSSIDRows->count();
            // ----------- [END] NSSIDs without alarms ---------- //

            // Build rows with SR.NO
            $rows = [];
            $srNo = 1;
            foreach ($NSSIDRows as $row) {
                $rows[] = [
                    'NSSID'     => $row->NSSID,
                    'Circle'    => $row->Circle,
                    'Site Type' => $row->Site_Type,
                    'Site Name' => $row->Site_Name,
                    'City'      => $row->city,
                ];
            }

            return [
                'columns' => [
                    'NSSID',
                    'Circle',
                    'Site Type',
                    'Site Name',
                    'City'
                ],
                'rows'   => $rows,
                'count'  => $countOfRecords
            ];
        } catch (\Exception $e) {
            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }

    public function getHPSMTTCallHistory()
    {
        $yesterday = Carbon::yesterday()->toDateString();

        $alarms = MTX_Alarm::select(
            'id',
            'MTX_HPSM_TT',
            'MTX_SPAN_CIR_NAME',
            'MTX_DOMAIN',
            'CREATED_AT',
            'MTX_NSSID',
            'IS_BUNCH_TT',
            'rca_name'
        )
            ->whereDate('CREATED_AT', $yesterday)
            ->with([
                'callHistory:HPSM_TT,call_history_id,created_at,call_id,caller_number,caller_name,call_duration,person_level,rec_url'
            ])
            ->get();

        $rows = [];

        foreach ($alarms as $alarm) {
            $date = Carbon::parse($alarm->CREATED_AT)->toDateString();

            $attempts   = count($alarm->callHistory);
            $answered   = $alarm->callHistory->whereNotNull('call_id')->where('call_duration', '>', 0)->count();
            $unanswered = $attempts - $answered;

            // Person-level wise counts
            $levels = range(1, 11);
            $levelData = [];

            foreach ($levels as $level) {
                $levelKey = "L{$level}";

                $answeredCount = $alarm->callHistory
                    ->where('person_level', $levelKey)   // <-- FIX HERE
                    ->whereNotNull('call_id')
                    ->where('call_duration', '>', 0)
                    ->count();

                $unansweredCount = $alarm->callHistory
                    ->where('person_level', $levelKey)   // <-- FIX HERE
                    ->count() - $answeredCount;

                $levelData["{$levelKey}-Answered"]   = $answeredCount;
                $levelData["{$levelKey}-Unanswered"] = $unansweredCount;
            }

            $rows[] = array_merge([
                'HPSM_TT'   => $alarm->MTX_HPSM_TT,
                'Date'      => $date,
                'Attempts'  => $attempts,
                'Answered'  => $answered,
                'Unanswered' => $unanswered,
            ], $levelData);
        }

        // Build dynamic columns list (L1–L11 automatically included)
        $columns = ['HPSM_TT', 'Date', 'Attempts', 'Answered', 'Unanswered'];
        foreach (range(1, 11) as $level) {
            $columns[] = "L{$level}-Answered";
            $columns[] = "L{$level}-Unanswered";
        }

        // echo "<pre>"; print_r($rows); echo "</pre>";
        return [
            'columns' => $columns,
            'rows'    => $rows,
        ];
    }



    public function siteTypeCountByCircleReport(Request $request)
    {

        try {

            // ----------- [START] Show count of NSSID without alarms (by NSSID) ---------- //
            $NSSIDDays = $request->alarm_range ?? 7;
            $NSSIDStartDate = now()->subDays($NSSIDDays)->toDateString();
            $NSSIDEndDate = now()->toDateString();

            $allNssids = DB::table('tbl_esclation_matrix')
                ->whereNotNull('NSS_ID')
                ->distinct()
                ->pluck('NSS_ID');

            $nssidsWithAlarms = DB::table('mtx_tbl_nds_alarm')
                ->whereNotNull('MTX_NSSID')
                ->whereBetween(DB::raw('DATE(CREATED_AT)'), [$NSSIDStartDate, $NSSIDEndDate])
                ->distinct('MTX_NSSID')
                ->pluck('MTX_NSSID');

            $nssidsWithoutAlarms = $allNssids->diff($nssidsWithAlarms);

            $siteTypes = DB::table('tbl_esclation_matrix');

            // if (!empty($request->site_type)) {
            //     $siteTypes->whereIn('SITE_TYPE', $request->site_type);
            // }

            $siteTypes = $siteTypes->where('SITE_TYPE', '!=', '')->distinct()->pluck('SITE_TYPE')->toArray();

            $circles = CircleMaster::where('status', 1);

            if (!empty($request->circle)) {
                $circles->whereIn('name', $request->circle);
            }

            $circles = $circles->pluck('name')->toArray();

            $pivot = [];
            foreach ($circles as $circle) {

                $pivot[$circle] = array_fill_keys($siteTypes, 0);

                foreach ($siteTypes as $key => $value) {

                    $nssidQuery1 = DB::table('tbl_esclation_matrix')->whereIn('NSS_ID', $nssidsWithoutAlarms)->where('SITE_TYPE', $value)->where('Owner_Circle', $circle)->count();

                    $pivot[$circle][$value] = $nssidQuery1;
                }
            }

            $data = [
                // 'siteTypeCountByCircle' => $siteTypeCountByCircle,
                'circle' => CircleMaster::where('status', 1)->select('name')->get(),
                'site_type' => $siteTypes,
                'pivot' => $pivot,
            ];

            return $this->commonController->response('success', 'All data fetch successfully !', $data, 200);
        } catch (\Exception $e) {
            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }

    public function exportSiteTypeCountByCircleReport(Request $request)
    {
        try {
            $NSSIDDays = $request->alarm_range ?? 7;
            $NSSIDStartDate = now()->subDays($NSSIDDays)->toDateString();
            $NSSIDEndDate = now()->toDateString();

            $allNssids = DB::table('tbl_esclation_matrix')
                ->whereNotNull('NSS_ID')
                ->distinct()
                ->pluck('NSS_ID');

            $nssidsWithAlarms = DB::table('mtx_tbl_nds_alarm')
                ->whereNotNull('MTX_NSSID')
                ->whereBetween(DB::raw('DATE(CREATED_AT)'), [$NSSIDStartDate, $NSSIDEndDate])
                ->distinct('MTX_NSSID')
                ->pluck('MTX_NSSID');

            $nssidsWithoutAlarms = $allNssids->diff($nssidsWithAlarms);

            $siteTypes = DB::table('tbl_esclation_matrix')
                ->where('SITE_TYPE', '!=', '')
                ->distinct()
                ->pluck('SITE_TYPE')
                ->toArray();

            $circles = CircleMaster::where('status', 1);
            if (!empty($request->circle)) {
                $circles->whereIn('name', $request->circle);
            }
            $circles = $circles->pluck('name')->toArray();

            $pivot = [];
            foreach ($circles as $circle) {
                $pivot[$circle] = array_fill_keys($siteTypes, 0);

                foreach ($siteTypes as $value) {
                    $count = DB::table('tbl_esclation_matrix')
                        ->whereIn('NSS_ID', $nssidsWithoutAlarms)
                        ->where('SITE_TYPE', $value)
                        ->where('Owner_Circle', $circle)
                        ->count();

                    $pivot[$circle][$value] = $count;
                }
            }

            $data = [
                'circle'    => $circles,
                'site_type' => $siteTypes,
                'pivot'     => $pivot,
            ];

            // ------------ START Export to CSV ----------------//
            $csvFileName = 'Site-Type-Count-By-Circle-' . date('Y-m-d') . '.csv';

            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            return response()->stream(function () use ($data) {
                $output = fopen('php://output', 'w');

                // ----- CSV Header -----
                $header = ['Sr. No', 'Circle'];
                foreach ($data['site_type'] as $siteType) {
                    $header[] = $siteType;
                }
                fputcsv($output, $header);

                // ----- CSV Rows -----
                $count = 1;
                foreach ($data['pivot'] as $circle => $row) {
                    $line = [$count++, $circle];
                    foreach ($data['site_type'] as $siteType) {
                        $line[] = $row[$siteType] ?? 0;
                    }
                    fputcsv($output, $line);
                }

                fclose($output);
            }, 200, $headers);
            // ------------ END Export to CSV ----------------//

        } catch (\Exception $e) {
            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }


    public function alarmCallHistoryReport(Request $request)
    {

        try {

            $page = max(1, (int)$request->query('page', 1));
            $limit = max(1, (int)$request->query('limit', 500));

            $alarmData = MTX_Alarm::select(
                'mtx_tbl_nds_alarm.id',
                'mtx_tbl_nds_alarm.MTX_UT_ID',
                'mtx_tbl_nds_alarm.MTX_HPSM_TT',
                'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                'mtx_tbl_nds_alarm.MTX_CITY',
                'mtx_tbl_nds_alarm.MTX_PRIORITY',
                'mtx_tbl_nds_alarm.MTX_DOMAIN',
                'mtx_tbl_nds_alarm.MTX_NODE_NAME',
                'mtx_tbl_nds_alarm.CATEGORY',
                'mtx_tbl_nds_alarm.CREATED_AT',
                'mtx_tbl_nds_alarm.IS_BUNCH_TT',
                'mtx_tbl_nds_alarm.MTX_ALARM_START_DATE',
                'mtx_tbl_nds_alarm.rca_name',
                'mtx_tbl_nds_alarm.MTX_NSSID',
                'tbl_esclation_matrix.NSS_ID',
                'tbl_esclation_matrix.SITE_TYPE',   // example fields
                'tbl_esclation_matrix.Site_Name'
            )
                ->leftJoin('tbl_esclation_matrix', 'tbl_esclation_matrix.NSS_ID', '=', 'mtx_tbl_nds_alarm.MTX_NSSID')
                ->with('callHistory')->where('mtx_tbl_nds_alarm.IS_BUNCH_TT', 'NO');

            if ($request->isMethod('post')) {

                if ($request->start_date && $request->end_date) {
                    $alarmData->whereBetween(DB::raw('DATE(mtx_tbl_nds_alarm.CREATED_AT)'), [$request->start_date, $request->end_date]);
                }
                if ($request->search) {

                    $alarmData->where(function ($query) use ($request) {

                        $query->orWhere('mtx_tbl_nds_alarm.MTX_UT_ID',  'LIKE', '%' . $request->search . '%')
                            ->orWhere('mtx_tbl_nds_alarm.MTX_HPSM_TT',  'LIKE', '%' . $request->search . '%');
                    });
                }

                if (!empty($request->circle)) {
                    $alarmData->whereIn('mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME', $request->circle);
                }
            } else {
                // Default: today's records
                $alarmData->whereDate('mtx_tbl_nds_alarm.CREATED_AT', '=', now()->toDateString());
            }

            $alarmData = $alarmData->orderBy('mtx_tbl_nds_alarm.id', 'DESC')->get();

            $grouped = [];

            foreach ($alarmData as $alarm) {

                $tt = $alarm['MTX_HPSM_TT'] ?? 'UNKNOWN_TT';

                if (!empty($alarm['callHistory']) && count($alarm['callHistory']) > 0) {

                    foreach ($alarm['callHistory'] as $key => $call) {

                        $personLevel = $call->person_level ?: 'Unknown';

                        $callDetails = [
                            'call_history_id' => $call->call_history_id,
                            'call_id' => $call->call_id,
                            'caller_name' => $call->caller_name,
                            'call_duration' => $call->call_duration,
                            'agent_number' => $call->agent_number,
                            'caller_number' => $call->caller_number,
                            'created_at' => $call->created_at,
                            'person_level' => $personLevel,
                        ];

                        if (!isset($grouped[$tt])) {
                            $grouped[$tt] = [
                                'id' => $call->call_history_id,
                                'HPSM_TT' => $tt,
                                'domain' => $alarm->MTX_DOMAIN,
                                'circle' => $alarm->MTX_SPAN_CIR_NAME,
                                'MTX_ALARM_START_DATE' => $alarm->MTX_ALARM_START_DATE,
                                'rca_name' => $alarm->rca_name,
                                'nss_id' => $alarm->MTX_NSSID,
                                'site_type' => $alarm->SITE_TYPE,
                                'site_name' => $alarm->Site_Name,
                                'call_history_data' => [],
                            ];
                        }

                        if (!isset($grouped[$tt]['call_history_data'][$personLevel])) {
                            $grouped[$tt]['call_history_data'][$personLevel] = [];
                        }

                        $grouped[$tt]['call_history_data'][$personLevel][] = $callDetails;
                    }
                } else {

                    $grouped[$tt] = [
                        'id' => $alarm->id,
                        'HPSM_TT' => $tt,
                        'domain' => $alarm->MTX_DOMAIN,
                        'circle' => $alarm->MTX_SPAN_CIR_NAME,
                        'MTX_ALARM_START_DATE' => $alarm->MTX_ALARM_START_DATE,
                        'rca_name' => $alarm->rca_name,
                        'nss_id' => $alarm->MTX_NSSID,
                        'site_type' => $alarm->SITE_TYPE,
                        'site_name' => $alarm->Site_Name,
                        'HPSM_TT_data' => [
                            'Unknown' => []
                        ]
                    ];
                }
            }

            $collection = collect(array_values($grouped));

            $paginated = new LengthAwarePaginator(
                $collection->forPage($page, $limit),
                $collection->count(),
                $limit,
                $page,
                ['path' => request()->url(), 'query' => request()->query()]
            );

            $data = [
                'alarmData' => $paginated,
                'circle' => CircleMaster::where('status', 1)->select('name')->get(),
            ];

            return $this->commonController->response('success', 'Data fetched successfully!', $data, 200);
        } catch (\Exception $e) {

            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }

    public function sleepingSiteReport(Request $request)
    {
        try {

            // ----------- [START] Show count of NSSID without alarms (by NSSID) ---------- //
            $NSSIDDays = $request->alarm_range ?? 7;
            $NSSIDStartDate = now()->subDays($NSSIDDays)->toDateString();
            $NSSIDEndDate = now()->toDateString();

            $allNssids = DB::table('tbl_esclation_matrix')->whereNotNull('NSS_ID')->distinct()->pluck('NSS_ID');

            $nssidsWithAlarms = DB::table('mtx_tbl_nds_alarm')->whereNotNull('MTX_NSSID')->whereBetween(DB::raw('DATE(CREATED_AT)'), [$NSSIDStartDate, $NSSIDEndDate])->distinct('MTX_NSSID')->pluck('MTX_NSSID');

            $nssidsWithoutAlarms = $allNssids->diff($nssidsWithAlarms);

            $nssidQuery = DB::table('tbl_esclation_matrix')->whereIn('NSS_ID', $nssidsWithoutAlarms);

            if (!empty($request->search)) {
                $nssidQuery->where('NSS_ID', 'like', '%' . $request->search . '%');
            }

            if (!empty($request->circle)) {
                $nssidQuery->whereIn('Owner_Circle', $request->circle);
            }

            if (!empty($request->site_type)) {
                $nssidQuery->whereIn('SITE_TYPE', $request->site_type);
            }

            $NSSIDRows = $nssidQuery->select('NSS_ID as NSSID', 'Owner_Circle as Circle', 'SITE_TYPE as Site Type', 'Site_Name as Site Name', 'city', 'PERSON3', 'MOB3', 'PERSON4', 'MOB4')->orderBy('Circle', 'ASC')->get();

            $countOfRecords = $NSSIDRows->count();
            // ----------- [END] Show count of NSSID without alarms (by NSSID) ---------- //

            // ----------- [START] Show count of nodes without alarms (by node name) ---------- //
            $nodeNameDays = $request->node_name_alarm_range ?? 7;
            $nodeNameStartDate = now()->subDays($nodeNameDays)->toDateString();
            $nodeNameEndDate = now()->toDateString();

            $allNode = DB::table('tbl_esclation_matrix')->whereNotNull('Node_Name')->where('Category', 'NSS')->pluck('Node_Name');

            $nodeNameWithAlarms = DB::table('mtx_tbl_nds_alarm')->whereNotNull('MTX_NODE_NAME')->whereBetween(DB::raw('DATE(CREATED_AT)'), [$nodeNameStartDate, $nodeNameEndDate])->distinct('MTX_NODE_NAME')->pluck('MTX_NODE_NAME');

            $nodeWithoutAlarms = $allNode->diff($nodeNameWithAlarms);

            $nodeNameQuery = DB::table('tbl_esclation_matrix')->whereIn('Node_Name', $nodeWithoutAlarms);

            if (!empty($request->node_name_search)) {
                $nodeNameQuery->where('Node_Name', 'like', '%' . $request->node_name_search . '%');
            }

            if (!empty($request->node_name_circle)) {
                $nodeNameQuery->whereIn('Owner_Circle', $request->node_name_circle);
            }

            if (!empty($request->node_name_site_type)) {
                $nodeNameQuery->whereIn('SITE_TYPE', $request->node_name_site_type);
            }

            $nodeNameRows = $nodeNameQuery
                ->select('Node_Name', 'Owner_Circle as Circle', 'SITE_TYPE as Site Type', 'Site_Name as Site Name', 'city', 'PERSON3', 'MOB3', 'PERSON4', 'MOB4')
                ->orderBy('Circle', 'ASC')
                ->get();

            $nodeCount = $nodeNameRows->count();
            // ----------- [END] Show count of nodes without alarms (by node name) ---------- //

            $data = [
                'rows' => $NSSIDRows,
                'count' => $countOfRecords,
                'nodeDataRows' => $nodeNameRows,
                'nodeCount' => $nodeCount,
                'circle' => CircleMaster::where('status', 1)->select('name')->get(),
                'site_type' => DB::table('tbl_esclation_matrix')->select('SITE_TYPE')->distinct()->get(),
            ];

            return $this->commonController->response('success', 'Data fetched successfully!', $data, 200);
        } catch (\Exception $e) {
            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }

    public function exportSleepingSiteReport(Request $request)
    {
        try {

            if ($request->report_category == 'NSSID') {

                $days = $request->alarm_range ?? 7;
                $startDate = now()->subDays($days)->toDateString();
                $endDate = now()->toDateString();

                $allNssids = DB::table('tbl_esclation_matrix')
                    ->whereNotNull('NSS_ID')
                    ->pluck('NSS_ID');

                $nssidsWithAlarms = DB::table('mtx_tbl_nds_alarm')
                    ->whereNotNull('MTX_NSSID')
                    ->whereBetween(DB::raw('DATE(CREATED_AT)'), [$startDate, $endDate])
                    ->distinct()
                    ->pluck('MTX_NSSID');

                $nssidsWithoutAlarms = $allNssids->diff($nssidsWithAlarms);

                $query = DB::table('tbl_esclation_matrix')
                    ->whereIn('NSS_ID', $nssidsWithoutAlarms);

                if (!empty($request->circle)) {

                    $circles = is_array($request->circle) ? $request->circle : explode(',', $request->circle);
                    $query->whereIn('Owner_Circle', $circles);
                }

                if (!empty($request->search)) {
                    $query->where('NSS_ID', $request->search);
                }

                if (!empty($request->site_type)) {
                    $siteTypes = is_array($request->site_type) ? $request->site_type : explode(',', $request->site_type);
                    $query->whereIn('SITE_TYPE', $siteTypes);
                }

                $dataRows = $query
                    ->select('NSS_ID as NSSID', 'Owner_Circle as Circle', 'SITE_TYPE as Site Type', 'Site_Name as Site Name', 'city', 'PERSON3', 'MOB3', 'PERSON4', 'MOB4')
                    ->orderBy('Circle', 'ASC')
                    ->get();

                $result = [];
                foreach ($dataRows as $index => $row) {
                    $result[] = [
                        'SR.NO' => $index + 1,
                        'NSSID' => $row->NSSID,
                        'Circle' => $row->Circle ?? '-',
                        'Site Name' => $row->{'Site Name'} ?? '-',
                        'Site Type' => $row->{'Site Type'} ?? '-',
                        'City' => $row->city ?? '-',
                        'PERSON3' => $row->PERSON3 ?? '-',
                        'MOB3' => $row->MOB3 ?? '-',
                        'PERSON4' => $row->PERSON4 ?? '-',
                        'MOB4' => $row->MOB4 ?? '-',
                    ];
                }

                $data = [
                    'rows' => $result
                ];

                // return $this->commonController->response('suc', "successmessage", $data, 200);


                if (empty($data)) {
                    return response()->json(['message' => 'All filtered NSSIDs have alarms in the selected period.'], 404);
                }

                // 6. Stream CSV
                $headers = [
                    "Content-type" => "text/csv",
                    "Content-Disposition" => "attachment; filename=NSSID-no-alarm_" . date('Y-m-d') . ".csv",
                    "Pragma" => "no-cache",
                    "Cache-Control" => "must-revalidate",
                    "Expires" => "0"
                ];

                return response()->stream(function () use ($data) {
                    $output = fopen('php://output', 'w');
                    fputcsv($output, ['NSSID', 'Circle', 'Site Name', 'Site Type', 'City', 'Level 3 (CZTM)', 'Level 4 (O & M Head)']);
                    foreach ($data['rows'] as $item) {
                        fputcsv($output, [
                            // $item['SR.NO'] ?? $index + 1,
                            $item['NSSID'] ?? '-',
                            $item['Circle'] ?? '-',
                            $item['Site Name'] ?? '-',
                            $item['Site Type'] ?? '-',
                            $item['City'] ?? '-',
                            ($item['PERSON3'] ?? '-') . ' (' . ($item['MOB3'] ?? '-') . ')',
                            ($item['PERSON4'] ?? '-') . ' (' . ($item['MOB4'] ?? '-') . ')'
                        ]);
                    }

                    fclose($output);
                }, 200, $headers);
            } else {

                $nodeNameDays = $request->node_name_alarm_range ?? 7;
                $nodeNameStartDate = now()->subDays($nodeNameDays)->toDateString();
                $nodeNameEndDate = now()->toDateString();

                $allNode = DB::table('tbl_esclation_matrix')->whereNotNull('Node_Name')->where('Category', 'NSS')->pluck('Node_Name');

                $nodeNameWithAlarms = DB::table('mtx_tbl_nds_alarm')->whereNotNull('MTX_NODE_NAME')->whereBetween(DB::raw('DATE(CREATED_AT)'), [$nodeNameStartDate, $nodeNameEndDate])->distinct('MTX_NODE_NAME')->pluck('MTX_NODE_NAME');

                $nodeWithoutAlarms = $allNode->diff($nodeNameWithAlarms);


                $nodeNameQuery = DB::table('tbl_esclation_matrix')->whereIn('Node_Name', $nodeWithoutAlarms);

                if (!empty($request->node_name_circle)) {

                    $circles = is_array($request->node_name_circle) ? $request->node_name_circle : explode(',', $request->node_name_circle);
                    $nodeNameQuery->whereIn('Owner_Circle', $circles);
                }

                if (!empty($request->node_name_search)) {
                    $nodeNameQuery->where('Node_Name', 'like', '%' . $request->node_name_search . '%');
                }

                if (!empty($request->node_name_site_type)) {
                    $siteTypes = is_array($request->node_name_site_type) ? $request->node_name_site_type : explode(',', $request->node_name_site_type);
                    $nodeNameQuery->whereIn('SITE_TYPE', $siteTypes);
                }

                $nodeNameRows = $nodeNameQuery
                    ->select('Node_Name', 'Owner_Circle as Circle', 'SITE_TYPE', 'Site_Name', 'city', 'PERSON3', 'MOB3', 'PERSON4', 'MOB4')
                    ->orderBy('Circle', 'ASC')
                    ->get();

                $headers = [
                    "Content-type" => "text/csv",
                    "Content-Disposition" => "attachment; filename=NSSID-no-alarm_" . date('Y-m-d') . ".csv",
                    "Pragma" => "no-cache",
                    "Cache-Control" => "must-revalidate",
                    "Expires" => "0"
                ];

                return response()->stream(function () use ($nodeNameRows) {
                    $output = fopen('php://output', 'w');
                    fputcsv($output, ['Node Name', 'Circle', 'Site Name', 'Site Type', 'City', 'Level 3 (CZTM)', 'Level 4 (O & M Head)']);
                    foreach ($nodeNameRows as $item) {
                        fputcsv($output, [
                            $item->Node_Name ?? '-',
                            $item->Circle ?? '-',
                            $item->Site_Name ?? '-',
                            $item->SITE_TYPE ?? '-',
                            $item->city ?? '-',
                            ($item->PERSON3 ?? '-') . ' (' . ($item->MOB3 ?? '-') . ')',
                            ($item->PERSON4 ?? '-') . ' (' . ($item->MOB4 ?? '-') . ')'
                        ]);
                    }

                    fclose($output);
                }, 200, $headers);
            }
        } catch (\Exception $e) {
            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }

    public function getNSSIDwiseAlarmTrends(Request $request)
    {

        try {

            // Search filter
            if ($request->isMethod('post')) {

                $mtx_alarm = MTX_Alarm::select(
                    'mtx_tbl_nds_alarm.rca_name',
                    'mtx_tbl_nds_alarm.MTX_NSSID',
                    'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                    'tbl_esclation_matrix.site_type',
                    DB::raw('count(*) as total')
                )
                    ->join('tbl_esclation_matrix', 'mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
                    ->where('mtx_tbl_nds_alarm.Domain', 'BSS')
                    ->whereNotNull('mtx_tbl_nds_alarm.rca_name')
                    ->whereNotNull('mtx_tbl_nds_alarm.MTX_NSSID')
                    ->groupBy(
                        'mtx_tbl_nds_alarm.rca_name',
                        'mtx_tbl_nds_alarm.MTX_NSSID',
                        'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                        'tbl_esclation_matrix.site_type'
                    );

                if ($request->start_date && $request->end_date) {

                    $mtx_alarm->whereRaw("DATE(mtx_tbl_nds_alarm.CREATED_AT) >= ? AND DATE(mtx_tbl_nds_alarm.CREATED_AT) <= ?", [
                        $request->start_date,
                        $request->end_date
                    ]);
                }

                if (!empty($request->circle)) {
                    $mtx_alarm->whereIn('mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME', $request->circle);
                }

                if (!empty($request->search)) {
                    $mtx_alarm->where('mtx_tbl_nds_alarm.MTX_NSSID', $request->search);
                }
            } else {

                $mtx_alarm = MTX_Alarm::select(
                    'mtx_tbl_nds_alarm.rca_name',
                    'mtx_tbl_nds_alarm.MTX_NSSID',
                    'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                    'tbl_esclation_matrix.site_type',
                    DB::raw('count(*) as total')
                )
                    ->join('tbl_esclation_matrix', 'mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
                    ->where('mtx_tbl_nds_alarm.Domain', 'BSS')
                    ->whereNotNull('mtx_tbl_nds_alarm.rca_name')
                    ->whereNotNull('mtx_tbl_nds_alarm.MTX_NSSID')
                    ->groupBy(
                        'mtx_tbl_nds_alarm.rca_name',
                        'mtx_tbl_nds_alarm.MTX_NSSID',
                        'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                        'tbl_esclation_matrix.site_type'
                    );
            }

            $mtx_alarm = $mtx_alarm->get();

            // $rcaNames = $mtx_alarm->pluck('rca_name')->unique()->values()->all();
            // Logic to show fixed alarm wise count
            $rcaNames = [
                'RCA: AC_FAIL',
                'RCA: HIGH_ROOM_TEMPERATURE',
                'RCA: SITE_ON_BATTERY',
                'RCA: LOW_BATTERY',
                'RCA: DG_FAIL_TO_START',
                'RCA: FIRE_AND_SMOKE',
                'RCA: RECTIFIER_FAIL',
            ];

            $alarmCountData = [];

            foreach ($mtx_alarm as $value) {
                $alarmCountData[$value->MTX_NSSID]['MTX_NSSID'] = $value->MTX_NSSID;
                $alarmCountData[$value->MTX_NSSID]['MTX_SPAN_CIR_NAME'] = $value->MTX_SPAN_CIR_NAME;
                $alarmCountData[$value->MTX_NSSID]['site_type'] = $value->site_type;
                $alarmCountData[$value->MTX_NSSID][$value->rca_name] = $value->total;
            }

            $result = [];
            $srNo = 1;

            foreach ($alarmCountData as $nssid => $data) {

                $row = ['SR.NO' => $srNo++, 'NSSID' => $nssid, 'Circle' => $data['MTX_SPAN_CIR_NAME'], 'Site Type' => $data['site_type']];
                $total = 0;

                foreach ($rcaNames as $rca) {

                    $row[$rca] = $data[$rca] ?? 0;
                    $total += $row[$rca];
                }
                $row['total_count'] = $total;
                $result[] = $row;
            }

            $data = [
                // 'mtx_alarm' => $mtx_alarm, 
                // 'alarmCountData' => $alarmCountData,    
                'columns' => array_merge(['SR.NO', 'NSSID'], ['Circle'], ['Site Type'], $rcaNames, ['Total Count']),
                'rows' => $result,
                'circle' => CircleMaster::where('status', 1)->select('name')->get(),
            ];

            // ------------ START Export to CSV ----------------//
            if ($request->has('export')) {

                return $this->commonController->response('success', 'All !', 'dfsgjhg', 200);

                $csvFileName = 'Alarm-count-list_' . date('Y-m-d') . '.csv';

                $headers = [

                    "Content-type" => "text/csv",
                    "Content-Disposition" => "attachment; filename=$csvFileName",
                    "Pragma" => "no-cache",
                    "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                    "Expires" => "0"
                ];

                return response()->stream(function () use ($data) {

                    $output = fopen('php://output', 'w');

                    $formattedHeaders = collect($data['columns'])->map(function ($column) {
                        return str_replace(['RCA:', '_'], ['', ' '], $column);
                    })->toArray();

                    fputcsv($output, $formattedHeaders);

                    foreach ($data as $alarm_count) {

                        fputcsv($output, [
                            $alarm_count['SR.NO'] ?? '0',
                            $alarm_count['NSSID'] ?? '-',
                            $alarm_count['Circle'] ?? '-',
                            $alarm_count['Site Type'] ?? '-',
                            $alarm_count['RCA: AC_FAIL'],
                            $alarm_count['RCA: HIGH_ROOM_TEMPERATURE'] ?? '0',
                            $alarm_count['RCA: SITE_ON_BATTERY'] ?? '0',
                            $alarm_count['RCA: LOW_BATTERY'] ?? '0',
                            $alarm_count['RCA: DG_FAIL_TO_START'] ?? '0',
                            $alarm_count['RCA: FIRE_AND_SMOKE'] ?? '0',
                            $alarm_count['RCA: RECTIFIER_FAIL'] ?? '0',
                            $alarm_count['total_count'] ?? '0'
                        ]);
                    }

                    fclose($output);
                }, 200, $headers);
            }
            // ------------ END Export to CSV ----------------//

            return $this->commonController->response('success', 'All data fetch successfully !', $data, 200);
        } catch (\Exception $e) {
            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }


    public function exportNSSIDwiseAlarmReport(Request $request)
    {

        try {

            $mtx_alarm = MTX_Alarm::select(
                'mtx_tbl_nds_alarm.rca_name',
                'mtx_tbl_nds_alarm.MTX_NSSID',
                'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                'tbl_esclation_matrix.site_type',
                DB::raw('count(*) as total')
            )
                ->join('tbl_esclation_matrix', 'mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
                ->where('mtx_tbl_nds_alarm.Domain', 'BSS')
                ->whereNotNull('mtx_tbl_nds_alarm.rca_name')
                ->whereNotNull('mtx_tbl_nds_alarm.MTX_NSSID')
                ->groupBy(
                    'mtx_tbl_nds_alarm.rca_name',
                    'mtx_tbl_nds_alarm.MTX_NSSID',
                    'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                    'tbl_esclation_matrix.site_type'
                );

            if ($request->start_date && $request->end_date) {
                $mtx_alarm->whereDate('mtx_tbl_nds_alarm.CREATED_AT', '>=', $request->start_date)
                    ->whereDate('mtx_tbl_nds_alarm.CREATED_AT', '<=', $request->end_date);
            }

            if (!empty($request->circle)) {

                $circles = is_array($request->circle) ? $request->circle : explode(',', $request->circle);
                $mtx_alarm->whereIn('mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME', $circles);
            }

            if (!empty($request->search)) {
                $mtx_alarm->where('mtx_tbl_nds_alarm.MTX_NSSID', $request->search);
            }

            $mtx_alarm = $mtx_alarm->get();

            // Logic to show fixed alarm wise count
            $rcaNames = [
                'RCA: AC_FAIL',
                'RCA: HIGH_ROOM_TEMPERATURE',
                'RCA: SITE_ON_BATTERY',
                'RCA: LOW_BATTERY',
                'RCA: DG_FAIL_TO_START',
                'RCA: FIRE_AND_SMOKE',
                'RCA: RECTIFIER_FAIL',
            ];

            $alarmCountData = [];

            foreach ($mtx_alarm as $value) {
                $alarmCountData[$value->MTX_NSSID]['MTX_NSSID'] = $value->MTX_NSSID;
                $alarmCountData[$value->MTX_NSSID]['MTX_SPAN_CIR_NAME'] = $value->MTX_SPAN_CIR_NAME;
                $alarmCountData[$value->MTX_NSSID]['site_type'] = $value->site_type;
                $alarmCountData[$value->MTX_NSSID][$value->rca_name] = $value->total;
            }

            $result = [];
            $srNo = 1;

            foreach ($alarmCountData as $nssid => $data) {

                $row = ['SR.NO' => $srNo++, 'NSSID' => $nssid, 'Circle' => $data['MTX_SPAN_CIR_NAME'], 'Site Type' => $data['site_type']];
                $total = 0;

                foreach ($rcaNames as $rca) {

                    $row[$rca] = $data[$rca] ?? 0;
                    $total += $row[$rca];
                }
                $row['total_count'] = $total;
                $result[] = $row;
            }

            $data = [
                'request' => $request->all(),
                'alarmCountData' => $alarmCountData,
                'columns' => array_merge(['SR.NO', 'NSSID'], ['Circle'], ['Site Type'], $rcaNames, ['Total Count']),
                'rows' => $result,
                'mtx_alarm' => $mtx_alarm,
            ];

            // ------------ START Export to CSV ----------------//
            $csvFileName = 'Alarm-count-list_' . date('Y-m-d') . '.csv';

            $headers = [

                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            return response()->stream(function () use ($data) {

                $output = fopen('php://output', 'w');

                $formattedHeaders = collect($data['columns'])->map(function ($column) {
                    return str_replace(['RCA:', '_'], ['', ' '], $column);
                })->toArray();

                fputcsv($output, $formattedHeaders);

                foreach ($data['rows'] as $alarm_count) {

                    fputcsv($output, [
                        $alarm_count['SR.NO'] ?? '0',
                        $alarm_count['NSSID'] ?? '-',
                        $alarm_count['Circle'] ?? '-',
                        $alarm_count['Site Type'] ?? '-',
                        $alarm_count['RCA: AC_FAIL'],
                        $alarm_count['RCA: HIGH_ROOM_TEMPERATURE'] ?? '0',
                        $alarm_count['RCA: SITE_ON_BATTERY'] ?? '0',
                        $alarm_count['RCA: LOW_BATTERY'] ?? '0',
                        $alarm_count['RCA: DG_FAIL_TO_START'] ?? '0',
                        $alarm_count['RCA: FIRE_AND_SMOKE'] ?? '0',
                        $alarm_count['RCA: RECTIFIER_FAIL'] ?? '0',
                        $alarm_count['total_count'] ?? '0'
                    ]);
                }

                fclose($output);
            }, 200, $headers);
            // ------------ END Export to CSV ----------------//

        } catch (\Exception $e) {
            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }

    public function exportReportController(Request $request)
    {
        try {

            $alarmData = MTX_Alarm::select(
                'mtx_tbl_nds_alarm.id',
                'mtx_tbl_nds_alarm.MTX_UT_ID',
                'mtx_tbl_nds_alarm.MTX_HPSM_TT',
                'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                'mtx_tbl_nds_alarm.MTX_CITY',
                'mtx_tbl_nds_alarm.MTX_PRIORITY',
                'mtx_tbl_nds_alarm.MTX_DOMAIN',
                'mtx_tbl_nds_alarm.MTX_NODE_NAME',
                'mtx_tbl_nds_alarm.CATEGORY',
                'mtx_tbl_nds_alarm.CREATED_AT',
                'mtx_tbl_nds_alarm.IS_BUNCH_TT',
                'mtx_tbl_nds_alarm.MTX_ALARM_START_DATE',
                'mtx_tbl_nds_alarm.rca_name',
                'mtx_tbl_nds_alarm.MTX_NSSID',
                'tbl_esclation_matrix.NSS_ID',
                'tbl_esclation_matrix.SITE_TYPE',   // example fields
                'tbl_esclation_matrix.Site_Name'
            )
                ->leftJoin('tbl_esclation_matrix', 'tbl_esclation_matrix.NSS_ID', '=', 'mtx_tbl_nds_alarm.MTX_NSSID')
                ->with('callHistory')->where('mtx_tbl_nds_alarm.IS_BUNCH_TT', 'NO');

            if ($request->start_date && $request->end_date) {
                $alarmData->whereBetween(DB::raw('DATE(mtx_tbl_nds_alarm.CREATED_AT)'), [$request->start_date, $request->end_date]);
            }
            if ($request->search) {
                $alarmData->where(function ($query) use ($request) {
                    $query->orWhere('mtx_tbl_nds_alarm.MTX_UT_ID',  'LIKE', '%' . $request->search . '%')
                        ->orWhere('mtx_tbl_nds_alarm.MTX_HPSM_TT',  'LIKE', '%' . $request->search . '%');
                });
            }
            if (!empty($request->circle)) {
                $circles = is_array($request->circle) ? $request->circle : explode(',', $request->circle);
                $alarmData->whereIn('mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME', $circles);
            }

            $alarmData = $alarmData->orderBy('id', 'DESC')->get();

            $rows = [];
            $srNo = 1;
            foreach ($alarmData as $alarm) {
                $row = [
                    'Sr. No' => $srNo++,
                    'Domain' => $alarm->MTX_DOMAIN,
                    'HPSMTT' => $alarm->MTX_HPSM_TT,
                    'Alarm Start Date' => $alarm->MTX_ALARM_START_DATE,
                    'Circle' => $alarm->MTX_SPAN_CIR_NAME,
                    'Alarm Type' => $alarm->rca_name,
                    'NSS ID' => $alarm->MTX_NSSID,
                    'Site Name' => $alarm->Site_Name,
                    'Site Type' => $alarm->SITE_TYPE,
                ];
                // Prepare Level 1 to Level 11 columns
                $callHistoryData = [];
                if (!empty($alarm['callHistory']) && count($alarm['callHistory']) > 0) {
                    foreach ($alarm['callHistory'] as $call) {
                        $level = $call->person_level ?: 'Unknown';
                        if (!isset($callHistoryData[$level])) {
                            $callHistoryData[$level] = [];
                        }
                        // Convert to IST (Asia/Kolkata)
                        $time = $call->created_at ? (\Carbon\Carbon::parse($call->created_at)->setTimezone('Asia/Kolkata')->format('d-m-Y H:i:s')) : '-';
                        $callHistoryData[$level][] = [
                            'name' => $call->caller_name ?? '-',
                            'number' => $call->caller_number ?? '-',
                            'duration' => $call->call_duration ?? 0,
                            'time' => $time,
                        ];
                    }
                }
                for ($i = 1; $i <= 11; $i++) {
                    $levelKey = 'L' . $i;
                    if (isset($callHistoryData[$levelKey]) && count($callHistoryData[$levelKey]) > 0) {
                        $levelDetails = [];
                        foreach ($callHistoryData[$levelKey] as $entry) {
                            $levelDetails[] = $entry['name'] . "\n" . $entry['number'] . "\n" . $entry['duration'] . " Sec | " . $entry['time'];
                        }
                        $row['Level ' . $i] = implode("\n---\n", $levelDetails);
                    } else {
                        $row['Level ' . $i] = '-';
                    }
                }
                $rows[] = $row;
            }

            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=alarm-call-history-" . date('Y-m-d') . ".csv",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate",
                "Expires" => "0"
            ];

            return response()->stream(function () use ($rows) {
                $output = fopen('php://output', 'w');
                $header = ['Sr. No', 'Domain', 'HPSMTT', 'Alarm Start Date', 'Circle', 'Alarm Type', 'NSS ID', 'Site Name', 'Site Type'];
                for ($i = 1; $i <= 11; $i++) {
                    $header[] = 'Level ' . $i;
                }
                fputcsv($output, $header);
                foreach ($rows as $row) {
                    // Convert multiline values to single line for CSV (replace \n with space or separator)
                    $csvRow = [];
                    foreach ($header as $col) {
                        $csvRow[] = isset($row[$col]) ? str_replace(["\n"], [" | "], $row[$col]) : '-';
                    }
                    fputcsv($output, $csvRow);
                }
                fclose($output);
            }, 200, $headers);
        } catch (\Exception $e) {
            return $this->commonController->response('failed', $e->getMessage(), [], 500);
        }
    }

    // Get Close TT List
    public function downloadAnsweredUnansweredCallsOld(Request $request, $created_at = null, $rec_url2 = null)
    {
        // Assuming the URL is something like: http://yourdomain.com/read/js?created_at={$yesterday}&rec_url2=rec_url2

        $yesterday = Carbon::yesterday()->toDateString();
        $createdAt = $created_at ?? $request->query('created_at', Carbon::yesterday()->toDateString());
        $recUrl2 = $rec_url2 ?? $request->query('rec_url2');
        // dd($createdAt, $recUrl2);
        // $yesterday = Carbon::parse('2024-07-14')->toDateString();
        try {

            $lastCalls = DB::table('call_history')
                ->select('SDTT_ID', DB::raw('MAX(created_at) as last_call_time'))
                ->groupBy('SDTT_ID');
            // $allCalls = DB::table('call_history')
            //     ->joinSub($lastCalls, 'latest_calls', function ($join) {
            //         $join->on('call_history.SDTT_ID', '=', 'latest_calls.SDTT_ID')
            //             ->on('call_history.created_at', '=', 'latest_calls.last_call_time');
            //     })
            //     ->join('user_master', 'call_history.USER_ID', '=', 'user_master.USER_ID')
            //     ->leftJoin('mtx_tbl_nds_alarm as mtx_alarm', function ($join) {
            //         $join->on('call_history.SDTT_ID', '=', 'mtx_alarm.MTX_UT_ID')
            //             ->where(function ($query) {
            //                 $query->where('mtx_alarm.CATEGORY', '=', 'NSS')
            //                     ->orWhere(function ($query) {
            //                         $query->where('mtx_alarm.CATEGORY', '=', 'BSS')
            //                             ->where('mtx_alarm.Sub_Category', '=', 'BSS-INFRA');
            //                     });
            //             });
            //     })
            //     ->select(
            //         'call_history.SDTT_ID',
            //         'mtx_alarm.rca_name',
            //         'mtx_alarm.MTX_NODE_NAME',
            //         'mtx_alarm.MTX_ALARM_START_TIME',
            //         'mtx_alarm.MTX_ALARM_START_DATE',
            //         'mtx_alarm.MTX_HPSM_TT_CREATION_DATE',
            //         'mtx_alarm.MTX_ALARM_END_TIME',
            //         'mtx_alarm.CREATED_AT',
            //         'call_history.HPSM_TT',
            //         'call_history.caller_name',
            //         'call_history.call_duration',
            //         'call_history.person_level',
            //         'call_history.rec_url2',
            //         'call_history.created_at as callStart',
            //         'user_master.FULL_NAME',
            //     );

            $lastCalls = $lastCalls->get();


            $allCalls = DB::table('call_history')
                ->join('user_master', 'call_history.USER_ID', '=', 'user_master.USER_ID')
                ->leftJoin('mtx_tbl_nds_alarm as mtx_alarm', function ($join) {
                    $join->on('call_history.SDTT_ID', '=', 'mtx_alarm.MTX_UT_ID')
                        ->where(function ($query) {
                            $query->where('mtx_alarm.CATEGORY', '=', 'NSS')
                                ->orWhere(function ($query) {
                                    $query->where('mtx_alarm.CATEGORY', '=', 'BSS')
                                        ->where('mtx_alarm.Sub_Category', '=', 'BSS-INFRA');
                                });
                        });
                })
                //->whereDate('call_history.created_at', $yesterday)
                ->select(
                    'call_history.SDTT_ID',
                    'mtx_alarm.rca_name',
                    'mtx_alarm.MTX_NODE_NAME',
                    'mtx_alarm.MTX_ALARM_START_TIME',
                    'mtx_alarm.MTX_ALARM_START_DATE',
                    'mtx_alarm.MTX_HPSM_TT_CREATION_DATE',
                    'mtx_alarm.MTX_ALARM_END_TIME',
                    'mtx_alarm.CREATED_AT',
                    'call_history.HPSM_TT',
                    'call_history.caller_name',
                    'call_history.call_duration',
                    'call_history.person_level',
                    'call_history.rec_url2',
                    'call_history.created_at as callStart',
                    'user_master.FULL_NAME',
                );
            //$allCalls = $allCalls->whereDate('call_history.created_at', $yesterday);

            $allCalls = $allCalls->whereDate('call_history.created_at', $createdAt);


            // DB::raw('SUM(CASE WHEN call_history.event = "Connected" THEN 1 ELSE 0 END) as answered_calls'),
            //     DB::raw('SUM(CASE WHEN call_history.event IS NULL THEN 1 ELSE 0 END) as unanswered_calls')
            if ($recUrl2 == 'ans') {
                //$allCalls = $allCalls->whereNotNull('call_history.rec_url2');
                $allCalls = $allCalls->where('call_history.event', 'connected');
            } elseif ($recUrl2 == 'unans') {
                //$allCalls = $allCalls->whereNull('call_history.rec_url2');
                $allCalls = $allCalls->whereNull('call_history.event');;
            }
            //$allCalls = $allCalls->whereNotNull('call_history.HPSM_TT');
            //$allCalls = $allCalls->orderBy('SDTT_ID', 'DESC')
            //->orderBy('call_history.person_level', 'ASC');
            $allCalls = $allCalls->get();
            // if ($recUrl2 == 'connected') {
            //     dd(count($allCalls));
            // }
            $result = [];
            $i_number = 1;
            foreach ($allCalls as $item) {
                try {
                    $item->SDTT_ID_index = $i_number++;
                    //if (!isset($result[$item->SDTT_ID])) {
                    $result[$item->SDTT_ID_index] = [
                        'HPSM_TT' => $item->HPSM_TT ?? '',
                        'SDTT_ID' => $item->SDTT_ID,
                        'rca_name' => $item->rca_name ?? '',
                        'MTX_NODE_NAME' => $item->MTX_NODE_NAME ?? '',
                        'MTX_ALARM_START_TIME' => $item->MTX_ALARM_START_TIME ?? '',
                        'MTX_ALARM_START_DATE' => $item->MTX_ALARM_START_DATE ?? '',
                        'MTX_HPSM_TT_CREATION_DATE' => $item->MTX_HPSM_TT_CREATION_DATE ?? '',
                        'MTX_UT_Date' => $item->CREATED_AT ?? '',
                        'MTX_ALARM_END_TIME' => $item->MTX_ALARM_END_TIME ?? '',
                        'caller_name' => $item->FULL_NAME,
                        'L_P_1_Name' => '',
                        'L_P_1_L_C_A_T' => '',
                        'L_P_1_C_S' => '',
                        'L_P_1_C_D' => '',
                        'L_P_2_Name' => '',
                        'L_P_2_L_C_A_T' => '',
                        'L_P_2_C_S' => '',
                        'L_P_2_C_D' => '',
                        'L_P_3_Name' => '',
                        'L_P_3_L_C_A_T' => '',
                        'L_P_3_C_S' => '',
                        'L_P_3_C_D' => '',
                        'L_P_4_Name' => '',
                        'L_P_4_L_C_A_T' => '',
                        'L_P_4_C_S' => '',
                        'L_P_4_C_D' => '',
                        'L_P_5_Name' => '',
                        'L_P_5_L_C_A_T' => '',
                        'L_P_5_C_S' => '',
                        'L_P_5_C_D' => '',
                        'L_P_6_Name' => '',
                        'L_P_6_L_C_A_T' => '',
                        'L_P_6_C_S' => '',
                        'L_P_6_C_D' => '',
                        'L_P_7_Name' => '',
                        'L_P_7_L_C_A_T' => '',
                        'L_P_7_C_S' => '',
                        'L_P_7_C_D' => '',
                        'L_P_8_Name' => '',
                        'L_P_8_L_C_A_T' => '',
                        'L_P_8_C_S' => '',
                        'L_P_8_C_D' => '',
                        'L_P_9_Name' => '',
                        'L_P_9_L_C_A_T' => '',
                        'L_P_9_C_S' => '',
                        'L_P_9_C_D' => '',
                        'L_P_10_Name' => '',
                        'L_P_10_L_C_A_T' => '',
                        'L_P_10_C_S' => '',
                        'L_P_10_C_D' => '',
                        'L_P_11_Name' => '',
                        'L_P_11_L_C_A_T' => '',
                        'L_P_11_C_S' => '',
                        'L_P_11_C_D' => '',
                    ];
                    //}

                    switch ($item->person_level) {
                        case 'L1':
                            $result[$item->SDTT_ID_index]['L_P_1_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_1_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_1_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_1_C_D'] = $item->call_duration;
                            break;
                        case 'L2':
                            $result[$item->SDTT_ID_index]['L_P_2_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_2_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_2_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_2_C_D'] = $item->call_duration;
                            break;
                        case 'L3':
                            $result[$item->SDTT_ID_index]['L_P_3_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_3_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_3_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_3_C_D'] = $item->call_duration;
                            break;

                        case 'L4':
                            $result[$item->SDTT_ID_index]['L_P_4_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_4_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_4_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_4_C_D'] = $item->call_duration;
                            break;
                        case 'L5':
                            $result[$item->SDTT_ID_index]['L_P_5_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_5_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_5_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_5_C_D'] = $item->call_duration;
                            break;
                        case 'L6':
                            $result[$item->SDTT_ID_index]['L_P_6_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_6_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_6_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_6_C_D'] = $item->call_duration;
                            break;

                        case 'L7':
                            $result[$item->SDTT_ID_index]['L_P_7_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_7_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_7_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_7_C_D'] = $item->call_duration;
                            break;
                        case 'L8':
                            $result[$item->SDTT_ID_index]['L_P_8_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_8_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_8_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_8_C_D'] = $item->call_duration;
                            break;

                        case 'L9':
                            $result[$item->SDTT_ID_index]['L_P_9_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_9_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_9_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_9_C_D'] = $item->call_duration;
                            break;

                        case 'L10':
                            $result[$item->SDTT_ID_index]['L_P_10_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_10_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_10_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_10_C_D'] = $item->call_duration;
                            break;

                        case 'L11':
                            $result[$item->SDTT_ID_index]['L_P_11_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_11_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_11_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_11_C_D'] = $item->call_duration;
                            break;
                    }
                } catch (\Throwable $e) {
                    // Catch the exception and dump detailed information
                    dd(
                        'message',
                        $e->getMessage(),            // Error message
                        'file',
                        $e->getFile(),                  // File where the error occurred
                        'line',
                        $e->getLine(),                  // Line number where the error occurred
                        'code',
                        $e->getCode(),                  // Error code
                        'trace',
                        $e->getTraceAsString(),        // Stack trace
                    );
                }
            }

            $allData = array_values($result);

            $csvFileName = 'answered_unanswered_calls' . date('Y-m-d_H-i-s') . '.csv';

            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            Log::debug("============================ answered un-answered calls export start : " . date('d-M-Y h:i:s A') . "============================");

            // Return the response with appropriate headers and file content
            return response()->stream(function () use ($allData) {
                $output = fopen('php://output', 'w');

                // Write headers to the CSV file
                fputcsv($output, [
                    'SN',
                    'HPSM_TT',
                    'Alarm Type',
                    'Node Name',
                    'DT Start',
                    'HPSM_TT Open',
                    'MTX UT Date',
                    'DT End',
                    'Person Name',
                    'L-1_P-1_Name',
                    'L-1_P-1_Last Call Attempt Time',
                    'L-1_P-1_Call Status',
                    'L-1_P-1_Call Duration',
                    'L-2_P-2_Name',
                    'L-2_P-2_Last Call Attempt Time',
                    'L-2_P-2_Call Status',
                    'L-2_P-2_Call Duration',
                    'L-3_P-3_Name',
                    'L-3_P-3_Last Call Attempt Time',
                    'L-3_P-3_Call Status',
                    'L-3_P-3_Call Duration',
                    'L-4_P-4_Name',
                    'L-4_P-4_Last Call Attempt Time',
                    'L-4_P-4_Call Status',
                    'L-4_P-4_Call Duration',
                    'L-5_P-5_Name',
                    'L-5_P-5_Last Call Attempt Time',
                    'L-5_P-5_Call Status',
                    'L-5_P-5_Call Duration',
                    'L-6_P-6_Name',
                    'L-6_P-6_Last Call Attempt Time',
                    'L-6_P-6_Call Status',
                    'L-6_P-6_Call Duration',
                    'L-7_P-7_Name',
                    'L-7_P-7_Last Call Attempt Time',
                    'L-7_P-7_Call Status',
                    'L-7_P-7_Call Duration',
                    'L-8_P-8_Name',
                    'L-8_P-8_Last Call Attempt Time',
                    'L-8_P-8_Call Status',
                    'L-8_P-8_Call Duration',
                    'L-9_P-9_Name',
                    'L-9_P-9_Last Call Attempt Time',
                    'L-9_P-9_Call Status',
                    'L-9_P-9_Call Duration',
                    'L-10_P-10_Name',
                    'L-10_P-10_Last Call Attempt Time',
                    'L-10_P-10_Call Status',
                    'L-10_P-10_Call Duration',
                    'L-11_P-11_Name',
                    'L-11_P-11_Last Call Attempt Time',
                    'L-11_P-11_Call Status',
                    'L-11_P-11_Call Duration'
                ]);

                foreach ($allData as  $index => $row) {
                    fputcsv($output, [
                        $index + 1,
                        $row['HPSM_TT'],
                        $row['rca_name'],
                        $row['MTX_NODE_NAME'],
                        $row['MTX_ALARM_START_TIME'],
                        $row['MTX_HPSM_TT_CREATION_DATE'],
                        $row['MTX_UT_Date'],
                        $row['MTX_ALARM_END_TIME'],
                        $row['caller_name'],
                        $row['L_P_1_Name'],
                        $row['L_P_1_L_C_A_T'],
                        $row['L_P_1_C_S'],
                        $row['L_P_1_C_D'],
                        $row['L_P_2_Name'],
                        $row['L_P_2_L_C_A_T'],
                        $row['L_P_2_C_S'],
                        $row['L_P_2_C_D'],
                        $row['L_P_3_Name'],
                        $row['L_P_3_L_C_A_T'],
                        $row['L_P_3_C_S'],
                        $row['L_P_3_C_D'],
                        $row['L_P_4_Name'],
                        $row['L_P_4_L_C_A_T'],
                        $row['L_P_4_C_S'],
                        $row['L_P_4_C_D'],
                        $row['L_P_5_Name'],
                        $row['L_P_5_L_C_A_T'],
                        $row['L_P_5_C_S'],
                        $row['L_P_5_C_D'],
                        $row['L_P_6_Name'],
                        $row['L_P_6_L_C_A_T'],
                        $row['L_P_6_C_S'],
                        $row['L_P_6_C_D'],
                        $row['L_P_7_Name'],
                        $row['L_P_7_L_C_A_T'],
                        $row['L_P_7_C_S'],
                        $row['L_P_7_C_D'],
                        $row['L_P_8_Name'],
                        $row['L_P_8_L_C_A_T'],
                        $row['L_P_8_C_S'],
                        $row['L_P_8_C_D'],
                        $row['L_P_9_Name'],
                        $row['L_P_9_L_C_A_T'],
                        $row['L_P_9_C_S'],
                        $row['L_P_9_C_D'],
                        $row['L_P_10_Name'],
                        $row['L_P_10_L_C_A_T'],
                        $row['L_P_10_C_S'],
                        $row['L_P_10_C_D'],
                        $row['L_P_11_Name'],
                        $row['L_P_11_L_C_A_T'],
                        $row['L_P_11_C_S'],
                        $row['L_P_11_C_D'],
                    ]);
                }

                fclose($output);
            }, 200, $headers);
            Log::debug("============================ answered un-answered calls export end : " . date('d-M-Y h:i:s A') . "============================");
        } catch (Exception $ex) {
            return $this->commonController->response('failed', $ex->getMessage(), [], 500);
        }
    }

    // send in new mail
    public function callReport24Hour(Request $request)
    {

        $yesterday = Carbon::yesterday()->toDateString();
        // $yesterday = Carbon::parse('2024-07-14')->toDateString();

        try {

            // Subquery for latest calls
            $lastCalls = DB::table('call_history')
                ->select('SDTT_ID', DB::raw('MAX(created_at) as last_call_time'))
                ->groupBy('SDTT_ID');

            // Main query
            $allCalls = DB::table('call_history')
                ->joinSub($lastCalls, 'latest_calls', function ($join) {
                    $join->on('call_history.SDTT_ID', '=', 'latest_calls.SDTT_ID')
                        ->on('call_history.created_at', '=', 'latest_calls.last_call_time');
                })
                ->join('user_master', 'call_history.USER_ID', '=', 'user_master.USER_ID')
                ->leftJoin('mtx_tbl_nds_alarm as mtx_alarm', function ($join) {
                    $join->on('call_history.SDTT_ID', '=', 'mtx_alarm.MTX_UT_ID')
                        ->where(function ($query) {
                            $query->where('mtx_alarm.CATEGORY', '=', 'NSS')
                                ->orWhere(function ($query) {
                                    $query->where('mtx_alarm.CATEGORY', '=', 'BSS')
                                        ->where('mtx_alarm.Sub_Category', '=', 'BSS-INFRA');
                                });
                        });
                })
                ->whereDate('call_history.created_at', $yesterday)
                ->whereNotNull('call_history.HPSM_TT')
                ->select(
                    DB::raw('COUNT(*) as total_calls'),
                    DB::raw('SUM(CASE WHEN call_history.rec_url2 IS NOT NULL THEN 1 ELSE 0 END) as answered_calls'),
                    DB::raw('SUM(CASE WHEN call_history.rec_url2 IS NULL THEN 1 ELSE 0 END) as unanswered_calls')
                )
                ->first();


            $subject = "Draft: CloudCatch - MTX SmartDesk - Answered and Un-Answered calls -  $yesterday";


            $to = "vinay.mishra@cloudcatch.co,amishra@cloudcatch.co, neha.kulkarni@cloudcatch.co, pulin.mishra@cloudcatch.co,cloudcatch24x7@gmail.com, brijeshpatel6299@gmail.com,srinivasan.ramakrishnan@vodafoneidea.com,pratyush.srivastava@vodafoneidea.com,shireesh.gupta@vodafoneidea.com,ankur.gupta2@vodafoneidea.com";

            $cc = "prakash.kumar@cloudcatch.co";

            $mail_content = '
            <html>
            <head>
                <style>
                    /* Define your inline CSS styles here */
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
                </style>
            </head>

            <body>
                <div class="container">
                    <div class="teambg">
                        <h1>Hello Stakeholders, <br>
                        Summary for Yesterday.
                        </h1>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th colspan="6" class="firstHeader">Answered / Un-Answered Calls Report</th>
                            </tr>

                            <tr class="tt-details">
                                <th>S/N</th>
                                <th>Total Calls</th>
                                <th>Answered</th>
                                <th>Un-Answered</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>1</td>
                                <td>' . $allCalls->total_calls . '</td>
                                <td>' . $allCalls->answered_calls . '</td>
                                <td>' . $allCalls->unanswered_calls . '</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td  colspan="6"><a href="https://smartdesk-2.vodafoneidea.com/apimtx/api/answered-unanswered-calls">Download details!</a></td>
                            </tr>
                        </tfoot>
                    </table>
                    <p>

                    <br><br>Regards,<br>
                    CloudCatch MTX SmartDesk SNOC Team
                    <br>Note – This is a system-generated mail. Do not reply.</p>
                </div>
            </body>
            </html>';

            Log::debug("============================ answered un-answered calls mail : " . date('d-M-Y h:i:s A') . "============================");
            //$response = $this->sendEmail($mail_content, $subject, $to, $cc);
            $response = CustomHelpers::sendMailSSHNew($to, $cc, $subject, $mail_content, 'Top_10_Worst_Nodes.csv');
        } catch (\Throwable $th) {
            Log::debug('ERROR IN E2E 24HOUR REPORT MAIL SENT: ' . $th->getMessage());
            dd($th->getMessage());
        }
    }

    // CSV - NodeNames where Alarms have NOT been generated in last 7 days. 
    public function alarmsNotGeneratedCSV(Request $request)
    {
        try {

            $totalNodes = Esclation::select('node_name', 'Owner_Circle')
                ->where('Category', 'NSS')
                ->whereNotNull('node_name')
                ->get()
                ->unique('node_name')
                ->filter(function ($item) {
                    return !is_null($item->node_name) && $item->node_name !== '';
                });

            $nodeNamesArray = $totalNodes->pluck('node_name')->toArray();

            $subQuery = DB::table('mtx_tbl_nds_alarm')
                ->select('MTX_NODE_NAME', DB::raw('MAX(CREATED_AT) as latest_created_at'))
                ->where('Category', 'NSS')
                ->whereIn('MTX_NODE_NAME', $nodeNamesArray)
                ->groupBy('MTX_NODE_NAME');

            $latestAlarms = DB::table('mtx_tbl_nds_alarm as main')
                ->joinSub($subQuery, 'sub', function ($join) {
                    $join->on('main.MTX_NODE_NAME', '=', 'sub.MTX_NODE_NAME')
                        ->on('main.CREATED_AT', '=', 'sub.latest_created_at');
                })
                ->select('main.MTX_HPSM_TT', 'main.MTX_SPAN_CIR_NAME', 'main.MTX_NODE_NAME', 'main.CREATED_AT')
                ->get()
                ->keyBy('MTX_NODE_NAME');

            // Combine results with unique node names
            $combinedResults = $totalNodes->map(function ($item) use ($latestAlarms) {
                $nodeName = $item->node_name;
                $ownerCircle = $item->Owner_Circle ?? '-'; // Get Owner_Circle or default to '-'

                if (isset($latestAlarms[$nodeName])) {
                    $alarm = $latestAlarms[$nodeName];
                    return [
                        'MTX_HPSM_TT' => $alarm->MTX_HPSM_TT,
                        'MTX_SPAN_CIR_NAME' => $ownerCircle, // Use Owner_Circle from $totalNodes
                        'MTX_NODE_NAME' => $alarm->MTX_NODE_NAME,
                        'CREATED_AT' => $alarm->CREATED_AT,
                    ];
                }
                return [
                    'MTX_HPSM_TT' => '-',
                    'MTX_SPAN_CIR_NAME' => $ownerCircle, // Use Owner_Circle from $totalNodes
                    'MTX_NODE_NAME' => $nodeName,
                    'CREATED_AT' => '-',
                ];
            });

            $startOfLastWeek = Carbon::now()->startOfWeek()->subDays(7)->toDateString(); // The Sunday before last
            $endOfLastWeek = Carbon::now()->startOfWeek()->subDay()->toDateString(); // Last Sunday

            $csvFileName = 'Node_Names_Not_In_Esclation_' . $startOfLastWeek . '_To_' . $endOfLastWeek . '.csv';

            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            Log::debug("============================ NodeNames where Alarms have NOT been generated in last 7 days. : " . $startOfLastWeek . "-" . $endOfLastWeek . "============================");

            // Return the response with appropriate headers and file content
            return response()->stream(function () use ($combinedResults) {
                $output = fopen('php://output', 'w');
                $sn = 1;
                // Write headers to the CSV file
                fputcsv($output, ['S/N', 'Node Name', 'Circle', 'Alarm Date (Last 7 Days)', 'Last Alarm RCVD (Ageing)', 'HPSM_TT']);

                foreach ($combinedResults as $row) {
                    $lRADate = $row['CREATED_AT'] !== '-' ? Carbon::parse($row['CREATED_AT'])->format('d-F-Y') : '-';

                    $LWADate = $row['CREATED_AT'] !== '-' ? Carbon::parse($row['CREATED_AT'])->between(Carbon::now()->startOfWeek()->subDays(7)->startOfDay(), Carbon::now()->startOfWeek()->subDay()->endOfDay()) ? Carbon::parse($row['CREATED_AT'])->format('d-F-Y') : '-' : '-';

                    fputcsv($output, [
                        $sn++,
                        $row['MTX_NODE_NAME'],
                        $row['MTX_SPAN_CIR_NAME'],
                        $LWADate,
                        $lRADate,
                        $row['MTX_HPSM_TT']
                    ]);
                }

                fclose($output);
            }, 200, $headers);
        } catch (Exception $ex) {
            return $this->commonController->response('failed', $ex->getMessage(), [], 500);
        }
    }

    // Mail - NodeNames where Alarms have NOT been generated in last 7 days. 
    public function alarmsNotGeneratedMail(Request $request)
    {
        try {

            // $startOfLastWeek = Carbon::now()->startOfWeek()->subDays(7)->toDateString(); // The Sunday before last
            // $endOfLastWeek = Carbon::now()->startOfWeek()->subDay()->toDateString(); // Last Sunday

            $startOfLastWeek = Carbon::now()->startOfWeek()->subDays(7)->startOfDay()->toDateTimeString(); // The Sunday before last
            $endOfLastWeek = Carbon::now()->startOfWeek()->subDay()->endOfDay()->toDateTimeString(); // Last Sunday

            $formattedStartDate = Carbon::now()->startOfWeek()->subDays(7)->format('d-m-Y');
            $formattedEndDate = Carbon::now()->startOfWeek()->subDays()->format('d-m-Y');

            $totalNodes = Esclation::where('Category', 'NSS')->distinct()->pluck('node_name')->filter()->toArray();

            $alarmNodeNames = MTX_Alarm::whereBetween('created_at', [$startOfLastWeek, $endOfLastWeek])
                ->where('Category', 'NSS')
                ->distinct()
                ->pluck('MTX_NODE_NAME')->filter()->toArray();

            $totalNodesNotInAlarm = count(array_diff($totalNodes, $alarmNodeNames));

            Log::debug("============================ Summary for Last 7 days mail end: " . date('d-M-Y h:i:s A') . "============================");

            $subject = "CloudCatch - MTX SmartDesk - Node-Names (No TTs Opened in Last 7 Days) - " . date('Y-m-d');

            // $to = "subarao.daske1@vodafoneidea.com, bijay.gupta@vodafoneidea.com, vinay.mishra@cloudcatch.co, prakash.kumar@cloudcatch.co, amishra@cloudcatch.co, neha.kulkarni@cloudcatch.co, pulin.mishra@cloudcatch.co, cloudcatch24x7@gmail.com, saket.shukla@cloudcatch.co, brijeshpatel6299@gmail.com, pratyush.srivastava@vodafoneidea.com";

            // $to = "vinay.mishra@cloudcatch.co, prakash.kumar@cloudcatch.co, neha.kulkarni@cloudcatch.co, cloudcatch24x7@gmail.com, brijeshpatel6299@gmail.com";
            $to = "brijeshpatel6299@gmail.com";

            $cc = "cloudcatch24x7@gmail.com";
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
                </style>
            </head>

            <body>
                <div class="container">
                    <div class="teambg">
                        <h1>Hello Stakeholders, <br>
                        Summary for Last 7 days. <br>
                        ( From ' . $formattedStartDate . ' To ' . $formattedEndDate . ' )
                        </h1>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th colspan="6" class="firstHeader">Node-Names (No TTs Opened in Last 7 Days)</th>
                            </tr>

                            <tr class="tt-details">
                                <th>S/N</th>
                                <th>Total Inventory (MTX)</th>
                                <th>Node Names ( No Alarm in Last 7 Days )</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>1</td>
                                <td>' . count($totalNodes) . '</td>
                                <td>' . $totalNodesNotInAlarm . '</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td  colspan="6">
                                <a href="https://smartdesk-2.vodafoneidea.com/apimtx/api/last-week-alarms-not-generated-report-download?startDate=' . $startOfLastWeek . '&endDate=' . $endOfLastWeek . '">Download details!</a></td>
                            </tr>
                        </tfoot>
                    </table>
                    <p>

                    <br><br>Regards,<br>
                    CloudCatch MTX SmartDesk SNOC Team
                    <br>Note – This is a system-generated mail. Do not reply.</p>
                </div>
            </body>
            </html>';

            // print_r($mail_content);
            // dd("hi");
            Log::debug("============================ Summary for Last 7 days mail end: " . date('d-M-Y h:i:s A') . "============================");
            $response = $this->sendEmail($mail_content, $subject, $to, $cc);
        } catch (Exception $ex) {
            return $this->commonController->response('failed', $ex->getMessage(), [], 500);
        }
    }

    // CSV - NodeNames where Alarms have NOT been generated in last 7 days. 
    public function testalarmsNotGeneratedCSV(Request $request)
    {
        try {

            $startDate = $request->input('startDate');
            $endDate = $request->input('endDate');

            if (!empty($startDate) && !empty($endDate)) {
                $startOfLastWeek = Carbon::parse($startDate)->startOfDay()->toDateTimeString();
                $endOfLastWeek = Carbon::parse($endDate)->endOfDay()->toDateTimeString();
            } else {
                $startOfLastWeek = Carbon::now()->startOfWeek()->subDays(7)->startOfDay()->toDateTimeString();
                $endOfLastWeek = Carbon::now()->startOfWeek()->subDay()->endOfDay()->toDateTimeString();
            }

            // dd($startOfLastWeek, $endOfLastWeek);

            $totalNodes = Esclation::select('node_name', 'Owner_Circle')
                ->where('Category', 'NSS')
                ->whereNotNull('node_name')
                ->get()
                ->unique('node_name')
                ->filter(function ($item) {
                    return !is_null($item->node_name) && $item->node_name !== '';
                });
            $nodeNamesArray = $totalNodes->pluck('node_name')->toArray();

            // dd($nodeNamesArray);

            $subQuery = DB::table('mtx_tbl_nds_alarm')
                ->select('MTX_NODE_NAME', DB::raw('MAX(CREATED_AT) as latest_created_at'))
                ->where('Category', 'NSS')
                ->whereIn('MTX_NODE_NAME', $nodeNamesArray)
                ->whereBetween('CREATED_AT', [$startOfLastWeek, $endOfLastWeek])
                ->groupBy('MTX_NODE_NAME');

            $latestAlarms = DB::table('mtx_tbl_nds_alarm as main')
                ->joinSub($subQuery, 'sub', function ($join) {
                    $join->on('main.MTX_NODE_NAME', '=', 'sub.MTX_NODE_NAME')
                        ->on('main.CREATED_AT', '=', 'sub.latest_created_at');
                })
                ->select('main.MTX_HPSM_TT', 'main.MTX_SPAN_CIR_NAME', 'main.MTX_NODE_NAME', 'main.CREATED_AT')
                ->whereBetween('main.CREATED_AT', [$startOfLastWeek, $endOfLastWeek])
                ->get()
                ->keyBy('MTX_NODE_NAME');

            // Combine results with unique node names
            $combinedResults = $totalNodes->map(function ($item) use ($latestAlarms) {
                $nodeName = $item->node_name;
                $ownerCircle = $item->Owner_Circle ?? '-'; // Get Owner_Circle or default to '-'

                if (isset($latestAlarms[$nodeName])) {
                    $alarm = $latestAlarms[$nodeName];
                    return [
                        'MTX_HPSM_TT' => $alarm->MTX_HPSM_TT,
                        'MTX_SPAN_CIR_NAME' => $ownerCircle, // Use Owner_Circle from $totalNodes
                        'MTX_NODE_NAME' => $alarm->MTX_NODE_NAME,
                        'CREATED_AT' => $alarm->CREATED_AT,
                    ];
                }
                return [
                    'MTX_HPSM_TT' => '-',
                    'MTX_SPAN_CIR_NAME' => $ownerCircle, // Use Owner_Circle from $totalNodes
                    'MTX_NODE_NAME' => $nodeName,
                    'CREATED_AT' => '-',
                ];
            });


            $csvFileName = 'Node_Names_Not_In_Esclation_' . $startOfLastWeek . '_To_' . $endOfLastWeek . '.csv';

            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            Log::debug("============================ NodeNames where Alarms have NOT been generated in last 7 days. : " . $startOfLastWeek . "-" . $endOfLastWeek . "============================");

            // Return the response with appropriate headers and file content
            return response()->stream(function () use ($combinedResults, $startOfLastWeek, $endOfLastWeek) {
                $output = fopen('php://output', 'w');
                $sn = 1;
                // Write headers to the CSV file
                fputcsv($output, ['S/N', 'Node Name', 'Circle', 'Alarm Date (Last 7 Days)', 'Last Alarm RCVD (Ageing)', 'HPSM_TT']);

                foreach ($combinedResults as $row) {
                    $lRADate = $row['CREATED_AT'] !== '-' ? Carbon::parse($row['CREATED_AT'])->format('d-F-Y') : '-';
                    // $LWADate = $row['CREATED_AT'] !== '-' ? Carbon::parse($row['CREATED_AT'])->between(Carbon::now()->startOfWeek()->subDays(7)->startOfDay(), Carbon::now()->startOfWeek()->subDay()->endOfDay()) ? Carbon::parse($row['CREATED_AT'])->format('d-F-Y') : '-' : '-';
                    $LWADate = $row['CREATED_AT'] !== '-' ? (Carbon::parse($row['CREATED_AT'])->between($startOfLastWeek, $endOfLastWeek) ? Carbon::parse($row['CREATED_AT'])->format('d-F-Y') : '-') : '-';

                    fputcsv($output, [
                        $sn++,
                        $row['MTX_NODE_NAME'],
                        $row['MTX_SPAN_CIR_NAME'],
                        $LWADate,
                        $lRADate,
                        $row['MTX_HPSM_TT']
                    ]);
                }

                fclose($output);
            }, 200, $headers);
        } catch (Exception $ex) {
            return $this->commonController->response('failed', $ex->getMessage(), [], 500);
        }
    }

    // Download - NodeNames where Open/Active Alarms greater than 7 days
    public function alarmsActiveMail(Request $request)
    {
        try {

            $greaterThan7Days = Carbon::now()->subDays(7)->startOfDay();
            $childRecords = ChildAlarms::select('ALARM_ID')->get();
            $alarmIds = $childRecords->pluck('ALARM_ID')->toArray();

            $alarms = MTX_Alarm::select(
                'MTX_HPSM_TT',
                'MTX_HPSM_TT_CREATION_DATE',
                'MTX_ALARM_START_DATE',
                'MTX_NODE_NAME',
                'MTX_SPAN_CIR_NAME',
                'rca_name',
                // DB::raw("
                //     CASE
                //         WHEN rca_name LIKE '%AC FAIL%' 
                //             OR rca_name LIKE '%AC_FAIL%' 
                //             OR rca_name LIKE '%PAC fail%' 
                //             OR rca_name LIKE '%PAC Input%' THEN 'AC/PAC_FAIL'
                //         WHEN rca_name LIKE '%RCA: HIGH_ROOM_TEMPERATURE%' 
                //             OR rca_name LIKE '%High Room%' THEN 'HRT'
                //         WHEN rca_name LIKE '%FIRE%' THEN 'FIRE_AND_SMOKE'
                //         WHEN rca_name LIKE '%LOW_BATTERY%' 
                //             OR rca_name LIKE '%BATTERY LOW%' 
                //             OR rca_name LIKE '%LOW BATTERY%' THEN 'LOW_BATTERY'
                //         WHEN rca_name LIKE '%site_on_battery%' 
                //             OR rca_name LIKE '%system on battery%' 
                //             OR rca_name LIKE '%load on ups%' THEN 'SITE_ON_BATTERY'
                //         WHEN rca_name LIKE '%fail dg%' 
                //             OR rca_name LIKE '%dg fail%' THEN 'DG_FAILED'
                //         ELSE 'MISC'
                //     END as rca_category
                // ")
            )
                ->whereNotIn('id', $alarmIds)
                ->where('CREATED_TIME', '<', $greaterThan7Days)
                ->where('CURRENT_STATUS', '=', 'OPEN')
                ->get();


            if ($request->has('download')) {

                $csvFileName = 'Active_open_alarms_greater_than_7_days_' . $greaterThan7Days . '.csv';

                $headers = [
                    "Content-type" => "text/csv",
                    "Content-Disposition" => "attachment; filename=$csvFileName",
                    "Pragma" => "no-cache",
                    "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                    "Expires" => "0"
                ];

                // Log::debug("============================ alarms open greater than 7 days. : " . $greaterThan7Days . "============================");

                // Return the response with appropriate headers and file content
                return response()->stream(function () use ($alarms) {
                    $output = fopen('php://output', 'w');
                    $sn = 1;

                    // Write headers to the CSV file
                    fputcsv($output, ['S/N', 'HPSM_TT', 'Alarm_Start_Date', 'HPSM_Open_Time', 'Node_Name', 'Circle', 'RCA_Name']);

                    foreach ($alarms as $row) {

                        fputcsv($output, [
                            $sn++,
                            $row['MTX_HPSM_TT'],
                            $row['MTX_ALARM_START_DATE'],
                            $row['MTX_HPSM_TT_CREATION_DATE'],
                            $row['MTX_NODE_NAME'],
                            $row['MTX_SPAN_CIR_NAME'],
                            $row['rca_name'],
                        ]);
                    }

                    fclose($output);
                }, 200, $headers);
            } else {

                // $subject = "CloudCatch - MTX SmartDesk - Active/Open Alarms Older Than 7 Days - " . date('Y-m-d');
                $subject = "CloudCatch - MTX SmartDesk - Active/Open Alarms Older Than 7 Days";

                $to = "pratyush.srivastava@vodafoneidea.com,srinivasan.ramakrishnan@vodafoneidea.com,prakash.kumar@cloudcatch.co, neha.kulkarni@cloudcatch.co, cloudcatch24x7@gmail.com,shireesh.gupta@vodafoneidea.com,ankur.gupta2@vodafoneidea.com";
                // $to = "brijeshpatel6299@gmail.com";

                $cc = "cloudcatch24x7@gmail.com";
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
                </style>
            </head>

            <body>
                <div class="container">
                    <div class="teambg">
                        <h1>Hello Stakeholders, <br>
                        Summary for Active/Open Alarms Older Than 7 Days.</h1>
                    </div>
                    
                    <table>
                        <thead>
                            <tr class="tt-details">
                                <th>S/N</th>
                                <th>HPSM TTs</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>1</td>
                                <td>' . count($alarms) . '</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td  colspan="6">
                                <a href="https://smartdesk-2.vodafoneidea.com/apimtx/api/alarms-open-greater-than-7-days?download">Download details!</a></td>
                            </tr>
                        </tfoot>
                    </table>
                    <p>

                    <br><br>Regards,<br>
                    CloudCatch MTX SmartDesk SNOC Team
                    <br>Note – This is a system-generated mail. Do not reply.</p>
                </div>
            </body>
            </html>';

                // print_r($mail_content);
                // dd("mail");
                Log::debug("=========== Summary for Last 7 days mail end: " . date('d-M-Y h:i:s A') . "========");
                $response = $this->sendEmail($mail_content, $subject, $to, $cc);
            }
        } catch (Exception $ex) {
            return $this->commonController->response('failed', $ex->getMessage(), [], 500);
        }
    }


    public function downloadE2EFlowByEmail(Request $request)
    {

        $downloadSource = $request->query('source');
        $errorLogResults = [];
        $alarmIds = ChildAlarms::pluck('ALARM_ID')->toArray();

        $yesterday = Carbon::yesterday()->toDateString();

        try {

            if ($downloadSource == 'DB') {

                $openedTTData = MTX_Alarm::with('childAlarms')
                    ->whereNotIn('id', $alarmIds)
                    ->whereIn('CURRENT_STATUS', ['OPEN', 'CLOSE'])
                    ->where(function ($query) {
                        $query->where('CATEGORY', 'NSS')
                            ->orWhere(function ($query) {
                                $query->where('CATEGORY', 'BSS')
                                    ->where('Sub_Category', 'BSS-INFRA');
                            });
                    })
                    ->whereDate('CREATED_AT', $yesterday)
                    ->get();


                $csvFileName = 'MTX-E2E-flow-performance_' . date('Y-m-d') . '.csv';
                $headers = [

                    "Content-type" => "text/csv",
                    "Content-Disposition" => "attachment; filename=$csvFileName",
                    "Pragma" => "no-cache",
                    "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                    "Expires" => "0"
                ];

                // Return the response with appropriate headers and file content
                return response()->stream(function () use ($openedTTData) {

                    $output = fopen('php://output', 'w');

                    // Write headers to the CSV file
                    fputcsv($output, ['MTX_HPSM_TT', 'Downtime_Start', 'HPSM OPEN TIME', 'Category', 'NodeName', 'CircleName', 'Vendor', 'Rca_name', 'Zone', 'Site', 'CCTT Json Rcvd Time', 'CCTT Create Time', 'CCTT Json Rcvd Delay', 'E2E TT Time(CC Create - HPSM Open)', 'CC Create Delay(CC Create - Json Time)', 'Status', 'Type', 'TT Created By']);

                    foreach ($openedTTData as $openData) {

                        //$HPSMTTDate = \Carbon\Carbon::parse($openData->created_at)->format('d-M-Y H:i:s');

                        $openTime = Carbon::parse($openData->MTX_HPSM_TT_CREATION_DATE);
                        $createdAt = Carbon::parse($openData->json_rcvd_time);
                        $diffInMinutes = $openTime->diffInMinutes($createdAt);
                        $diffInSeconds = $openTime->diffInSeconds($createdAt);

                        if ($openData->MTX_HPSM_TT_CREATION_DATE && $openData->json_rcvd_time) {
                            $json_rcvd_minus_open_time = $diffInMinutes . " min " . $diffInSeconds % 60 . " sec";
                        } else {
                            $json_rcvd_minus_open_time = "-";
                        }


                        $e2eTTopenTime = Carbon::parse($openData->MTX_HPSM_TT_CREATION_DATE);
                        $e2eTTcreatedAt = Carbon::parse($openData->CREATED_AT);
                        $e2eTTdiffInMinutes = $e2eTTopenTime->diffInMinutes($e2eTTcreatedAt);
                        $e2eTTdiffInSeconds = $e2eTTopenTime->diffInSeconds($e2eTTcreatedAt);

                        if ($openData->MTX_HPSM_TT_CREATION_DATE && $openData->CREATED_AT) {
                            $cc_create_minus_open_time =  $e2eTTdiffInMinutes . " min " . $e2eTTdiffInSeconds % 60 . " sec";
                        } else {
                            $cc_create_minus_open_time = "-";
                        }


                        $CCTTDelayopenTime = Carbon::parse($openData->CREATED_AT);
                        $CCTTDelaycreatedAt = Carbon::parse($openData->json_rcvd_time);
                        $CCTTDelaydiffInMinutes = $CCTTDelayopenTime->diffInMinutes($CCTTDelaycreatedAt);
                        $CCTTDelaydiffInSeconds = $CCTTDelayopenTime->diffInSeconds($CCTTDelaycreatedAt);

                        if ($openData->CREATED_AT && $openData->json_rcvd_time) {
                            $json_rcvd_minus_cc_create = $CCTTDelaydiffInMinutes . " min " . $CCTTDelaydiffInSeconds % 60 . " sec";
                        } else {
                            $json_rcvd_minus_cc_create = "-";
                        }

                        fputcsv($output, [$openData->MTX_HPSM_TT, $openData->MTX_ALARM_START_DATE, $openData->MTX_HPSM_TT_CREATION_DATE, $openData->CATEGORY, $openData->MTX_NODE_NAME, $openData->MTX_SPAN_CIR_NAME, $openData->MTX_VENDOR, $openData->rca_name, $openData->MTX_ZONE, $openData->MTX_SITE_NAME, $openData->json_rcvd_time, $openData->CREATED_AT, $json_rcvd_minus_open_time, $cc_create_minus_open_time, $json_rcvd_minus_cc_create, $openData->CURRENT_STATUS, $openData->MTX_HPSM_FLAG, $openData->CREATED_BY]);
                    }

                    fclose($output);
                }, 200, $headers);
            } else {

                $filterCriteriaFilePath = public_path('Error_Bucket/' . $yesterday);

                if (File::isDirectory($filterCriteriaFilePath)) {

                    $files = File::files($filterCriteriaFilePath);

                    foreach ($files as $file) {

                        $fileContents = File::get($file);
                        $error_log_data = json_decode($fileContents, true);

                        if (is_array($error_log_data)) {

                            foreach ($error_log_data as $log) {

                                if ($log['MTX_VENDOR'] == 'VERTIVE') {
                                    if (!in_array($log, $errorLogResults)) {
                                        $errorLogResults[] = $log;
                                        //break 2;
                                    }
                                }
                            }
                        }
                    }
                }

                $unique_data = [];
                $seen_mtx_hpsm_tt = [];
                foreach ($errorLogResults as $entry) {

                    if (!in_array($entry['MTX_HPSM_TT'], $seen_mtx_hpsm_tt)) {
                        $unique_data[] = $entry;
                        $seen_mtx_hpsm_tt[] = $entry['MTX_HPSM_TT'];
                    }
                }


                $csvFileName = 'MTX-Error-Bucket-Data' . $yesterday . '.csv';

                $headers = [
                    "Content-type" => "text/csv",
                    "Content-Disposition" => "attachment; filename=$csvFileName",
                    "Pragma" => "no-cache",
                    "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                    "Expires" => "0"
                ];

                return response()->stream(function () use ($unique_data) {
                    $output = fopen('php://output', 'w');
                    fputcsv($output, [
                        'HPSM TT',
                        'Downtime Start',
                        'HPSM Open Time',
                        'Vendor',
                        'Circle Name',
                        'Node Name',
                        'Category',
                        'Sub Category',
                        'Subtype',
                        'Priority',
                        'Rca Name',
                        'Resolution',
                        'Issue Content',
                        'Error Bucket'
                    ]);

                    foreach ($unique_data as $openData) {

                        fputcsv($output, [

                            $openData['MTX_HPSM_TT'] ?? '--',
                            $openData['MTX_ALARM_START_DATE'] ?? '--',
                            $openData['MTX_HPSM_TT_CREATION_DATE'] ?? '--',
                            $openData['MTX_VENDOR'] ?? '--',
                            $openData['MTX_SPAN_CIR_NAME'] ?? '--',
                            $openData['MTX_NODE_NAME'] ?? '--',
                            $openData['CATEGORY'] ?? '--',
                            $openData['Sub_Category'] ?? '--',
                            $openData['subtype'] ?? '--',
                            $openData['MTX_PRIORITY'] ?? '--',
                            $openData['rca_name'] ?? '--',
                            $openData['Resolution'] ?? '--',
                            $openData['Issue_Content'] ?? '--',
                            $openData['Error_Bucket'] ?? '--',

                        ]);
                    }

                    fclose($output);
                }, 200, $headers);
            }
        } catch (\Throwable $th) {

            return $th->getMessage();
        }
    }


    public function downloadSLAByEmail(Request $request)
    {

        $apiName = $request->query('type', 'all');
        $yesterday = Carbon::yesterday()->toDateString();

        try {
            $fileName = "";

            // Prepare the latestCalls subquery
            $latestCalls = DB::table('call_history')
                ->select('SDTT_ID', DB::raw('MAX(created_at) as last_call_time'))
                ->groupBy('SDTT_ID');

            // Build the main query
            $query = DB::table('call_history')
                ->joinSub($latestCalls, 'latest_calls', function ($join) {
                    $join->on('call_history.SDTT_ID', '=', 'latest_calls.SDTT_ID')
                        ->on('call_history.created_at', '=', 'latest_calls.last_call_time');
                })
                ->join('user_master', 'call_history.USER_ID', '=', 'user_master.USER_ID')
                ->leftJoin('mtx_tbl_nds_alarm as mtx_alarm', function ($join) {
                    $join->on('call_history.SDTT_ID', '=', 'mtx_alarm.MTX_UT_ID')
                        ->whereIn('mtx_alarm.Domain', ['MTX', 'BSS']);
                })
                ->whereDate('call_history.created_at', $yesterday)
                ->whereNotNull('call_history.HPSM_TT');

            // Add conditions based on the API name
            if ($apiName == 'with_in_sla') {
                $fileName = "with_in_sla_";
                $query->select(
                    'mtx_alarm.MTX_UT_ID',
                    DB::raw('COUNT(CASE WHEN TIMESTAMPDIFF(MINUTE, mtx_alarm.created_time, latest_calls.last_call_time) <= 20 THEN 1 END) as with_in_sla')
                )->groupBy('mtx_alarm.MTX_UT_ID')
                    ->having('with_in_sla', '>', 0);
            } elseif ($apiName == 'out_of_sla') {
                $fileName = "out_of_sla_";
                $query->select(
                    'mtx_alarm.MTX_UT_ID',
                    DB::raw('COUNT(CASE WHEN TIMESTAMPDIFF(MINUTE, mtx_alarm.created_time, latest_calls.last_call_time) > 20 THEN 1 END) as out_of_sla')
                )->groupBy('mtx_alarm.MTX_UT_ID')
                    ->having('out_of_sla', '>', 0);
            } else {
                $fileName = "overall_STTD_";
                $query->select('mtx_alarm.MTX_UT_ID');
            }

            // Get the MTX_UT_IDs
            $MTX_UT_IDs = $query->pluck('mtx_alarm.MTX_UT_ID')->toArray();

            // Fetch data including columns from both tables
            $openedTTData = DB::table('mtx_tbl_nds_alarm as mtx_alarm')
                ->select(
                    'mtx_alarm.MTX_HPSM_TT',
                    'mtx_alarm.MTX_UT_ID',
                    'mtx_alarm.MTX_ZONE as MTX_ZONE',
                    'mtx_alarm.MTX_SPAN_CIR_NAME as SPAN_CIRCLE_OWNER',
                    'mtx_alarm.CATEGORY',
                    'mtx_alarm.MTX_ALARM_START_DATE',
                    'mtx_alarm.MTX_HPSM_TT_CREATION_DATE',
                    'mtx_alarm.MTX_ALARM_END_DATE',
                    'mtx_alarm.CREATED_AT',
                    'mtx_alarm.Sub_Category',
                    'mtx_alarm.rca_name',
                    'mtx_alarm.MTX_NODE_NAME',
                    'mtx_alarm.MTX_MTTR',
                    'call_history.call_id',
                    'call_history.agent_number',
                    'call_history.caller_name',
                    'call_history.call_duration',
                    'call_history.just_spoke_level',
                    'call_history.just_spoke_reason'
                )
                ->leftJoin('call_history', 'mtx_alarm.MTX_UT_ID', '=', 'call_history.SDTT_ID')
                ->whereIn('mtx_alarm.MTX_UT_ID', $MTX_UT_IDs)
                ->get();

            $csvFileName = $fileName . date('Y-m-d') . '.csv';

            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            // Return the response with appropriate headers and file content
            return response()->stream(function () use ($openedTTData) {
                $output = fopen('php://output', 'w');

                // Write headers to the CSV file
                fputcsv($output, [
                    'HPSMTT',
                    'Alaram Type',
                    'Circle',
                    'Node Name',
                    'Downtime Start',
                    'HPSM OpenTime',
                    'CCTT Created Time',
                    'Downtime End',
                    'MTTR',
                    'Category',
                    'Sub-Category',
                    'B Party Name',
                    'Call Duration',
                    'Just Spoke Level',
                    'Just Spoke Reason'
                ]);

                foreach ($openedTTData as $openData) {
                    fputcsv($output, [
                        $openData->MTX_HPSM_TT,
                        $openData->rca_name,
                        $openData->SPAN_CIRCLE_OWNER,
                        $openData->MTX_NODE_NAME,
                        $openData->MTX_ALARM_START_DATE,
                        $openData->MTX_HPSM_TT_CREATION_DATE,
                        $openData->CREATED_AT,
                        $openData->MTX_ALARM_END_DATE,
                        $openData->MTX_MTTR,
                        $openData->CATEGORY,
                        $openData->Sub_Category,
                        $openData->caller_name,
                        $openData->call_duration,
                        $openData->just_spoke_level,
                        $openData->just_spoke_reason

                    ]);
                }

                fclose($output);
            }, 200, $headers);
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function sendTop10WorstNodesByDomain()
    {

        $htmlContent = "<!DOCTYPE html>
                    <html>
                    <head>
                        <title>Top 20 Worst Performing Nodes</title>
                    </head>
                    <body>";

        $yesterday = date('Y-m-d', strtotime('-1 day'));
        // Get the top 10 worst-performing MTX_NODE_NAME by count for each MTX_DOMAIN
        DB::statement("SET SESSION sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''));");

        $topNodes = DB::table('mtx_tbl_nds_alarm')
            ->select('MTX_DOMAIN', 'subtype', 'MTX_NODE_NAME', 'MTX_NSSID', 'MTX_SPAN_CIR_NAME', DB::raw('COUNT(*) as count'))
            ->whereDate('MTX_HPSM_TT_CREATION_DATE', $yesterday)
            ->groupBy('MTX_DOMAIN', 'MTX_NODE_NAME')
            ->orderByDesc('count')
            ->get()
            ->groupBy('MTX_DOMAIN');


        $this->sendTop10WorstNodesByDomainCsv();

        // Iterate over each domain and format the data for email
        foreach ($topNodes as $domain => $nodes) {

            $top10 = $nodes->take(20); // Get top 10 by count

            // Create the HTML table for email body
            $htmlContent .= "<h3>Top 20 Worst Performing MTX_NODE_NAME for Domain: " . ($domain ?? '') . ' - ' . date('d M Y', strtotime('-1 day')) . "</h3>";

            // $htmlContent .= "<table border='1' cellpadding='5' cellspacing='0' style='border-collapse: collapse;'>";
            $htmlContent .= "<table border='1' cellpadding='5' cellspacing='0' >";
            //$htmlContent .= "<thead><tr><th>S/N</th><th>MTX_NODE_NAME</th><th>Count</th></tr></thead>";
            $htmlContent .= "<thead><tr><th>S/N</th><th>MTX_NODE_NAME</th><th>NSSID</th><th>CIRCLE</th> <th>Sub Type</th><th>Count</th></tr></thead>";

            $htmlContent .= "<tbody>";

            foreach ($top10 as $index => $node) {


                $serialNumber = $index + 1; // Adding serial number

                $htmlContent .= "<tr><td>" . ($serialNumber ?? '') . "</td><td>" . ($node->MTX_NODE_NAME ?? '') . "</td><td>" . ($node->MTX_NSSID ?? '') . "</td><td>" . ($node->MTX_SPAN_CIR_NAME ?? '') . "</td><td>" . str_replace(['bts', 'bsc_nokia', 'bsc'], ['Strategic Site', 'BSC', 'BSC'], ($node->subtype ?? '')) . "</td><td>" . ($node->count ?? '') . "</td></tr>";
            }

            $htmlContent .= "</tbody></table>";
        }

        $htmlContent .= "</body>
                    </html>";
        $to = 'pratyush.srivastava@vodafoneidea.com,ankur.gupta2@vodafoneidea.com,shireesh.gupta@vodafoneidea.com,srinivasan.ramakrishnan@vodafoneidea.com,prakash.kumar@cloudcatch.co,pulin.mishra@cloudcatch.co,jeyamurugan.u@vodafoneidea.com';
        $cc = "mtx.smartdesk@vodafoneidea.com,prakash.kumar@cloudcatch.co,cloudcatch24x7@gmail.com,aakruti.bhutkar@cloudcatch.co";
        $mail_content = $htmlContent;

        $subject = "MTX & BSS Infra Reports for the 20 worst-performing nodes in PAN India -" . date('d M Y', strtotime('-1 day'));

        //$response = $this->sendMailSSH($to, $cc, $subject, $mail_content);

        $response = CustomHelpers::top10endMailWithFileAttach($to, $cc, $subject, $mail_content, 'Top_20_Worst_Nodes.csv');

        return response($htmlContent);
    }

    public function sendTop10WorstNodesByDomainCsv()
    {

        // Fetch all detailed records
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $detailedRecords = DB::table('mtx_tbl_nds_alarm')->orderByDesc('MTX_DOMAIN')->whereDate('MTX_HPSM_TT_CREATION_DATE', $yesterday)
            ->select(
                'id',
                'MTX_UT_ID',
                'MTX_CR_NO',
                'MTX_HPSM_TT',
                'MTX_HPSM_TT_CREATION_DATE',
                'MTX_HPSM_TT_CREATION_TIME',
                'MTX_ALARM_START_DATE',
                'MTX_ALARM_START_TIME',
                'MTX_VENDOR',
                'MTX_SPAN_CIR_NAME',
                'MTX_CITY',
                'MTX_ZONE',
                'MTX_SUB_ZONE',
                'MTX_DOMAIN',
                'MTX_SUB_DOMAIN',
                'MTX_VTH_ID',
                'MTX_NSSID',
                'MTX_SITE_NAME',
                'MTX_PRIORITY',
                'MTX_ALARM_ID',
                'MTX_NODE_TYPE',
                'MTX_NODE_NAME',
                'MTX_NODE_ID',
                'MTX_SPECIFIC_PROBLEM',
                'MTX_ALARM_ISSUES_DETAILS',
                'MTX_SERVICE_IMPACT',
                'MTX_IMPACT_DETAILS',
                'MTX_UPDATE',
                'MTX_RFO',
                'MTX_EVENT_UPDATE_DATE',
                'MTX_EVENT_UPDATE_TIME',
                'MTX_INCIDENT_UPDATE',
                'MTX_EVENT_ACTIVITIES',
                'MTX_ALARM_END_DATE',
                'MTX_ALARM_END_TIME',
                'record_update_time',
                'MTX_MTTR',
                'CURRENT_STATUS',
                'REPEAT_UPDATE',
                'CloudCatch_TT_Status',
                'COMMENTS',
                'AFFECTED_CI',
                'CATEGORY',
                'RCA',
                'rca_name',
                'Impact_Sms',
                'Sec_Assignment',
                'Resolution',
                'Issue_Content',
                'Remark_Sms',
                'Sub_Category',
                'Product_Type',
                'AO_CREATION_TIME',
                'STATUS',
                'MTX_HPSM_FLAG',
                'CREATED_AT',
                'UPDATED_AT',
                'CREATED_BY',
                'UPDATED_BY',
                'SPAN_ID',
                'SPAN_CIRCLE_OWNER',
                'response',
                'Severity',
                'IS_BUNCH_TT',
                'Issue_Resolved_Date',
                'Issue_Resolved_Time',
                'subtype',
                'OSS_Node_ID',
                'CI_Type',
                'ClosedBy',
                'ClosedTime',
                'priority_by_p',
                'priority_by_subtype',
                'CREATED_TIME',
                'UPDATED_TIME',
                'json_rcvd_time',
                'ip_address',
                'IP_VENDOR',
                'sync_status',
                'Domain',
                'hpsm_sync_date_time'
            )
            ->get(); // Retrieve all records from the table

        Log::debug(' ====================================================> Detailed records fetched.');

        // Set the path to store the CSV
        $csvDirectory = public_path('csvAttech');

        // Check if the directory exists, create it if not
        if (!is_dir($csvDirectory)) {
            mkdir($csvDirectory, 0755, true); // Create the directory if it doesn't exist
        }

        // Set the filename with the current date and time (must match the name used in mail attachment)
        $csvFileName = 'Top_20_Worst_Nodes.csv';
        $csvFilePath = $csvDirectory . DIRECTORY_SEPARATOR . $csvFileName;

        // Open the file for writing
        $csv = fopen($csvFilePath, 'w');

        // Write the header row to the CSV file
        fputcsv($csv, [
            'S/N',
            'HPSM TT',
            'HPSM TT CREATION DATE',
            'HPSM TT CREATION TIME',
            'ALARM START DATE',
            'ALARM START TIME',
            'SPAN CIR NAME',
            'ZONE',
            'DOMAIN',
            'NSSID',
            'NODE NAME',
            'ALARM END DATE',
            'ALARM END TIME',
            'subtype'
        ]);

        // Iterate over the detailed records and write each record to the CSV file
        $counter = 1;
        foreach ($detailedRecords as $record) {
            $csvRecord = [];
            // Add the serial number (S/N)
            $csvRecord[] = $counter++;

            // Write each field value to the CSV record as it is (no modification needed)
            $csvRecord[] = $record->MTX_HPSM_TT;
            $csvRecord[] = $record->MTX_HPSM_TT_CREATION_DATE;
            $csvRecord[] = $record->MTX_HPSM_TT_CREATION_TIME;
            $csvRecord[] = $record->MTX_ALARM_START_DATE;
            $csvRecord[] = $record->MTX_ALARM_START_TIME;
            $csvRecord[] = $record->MTX_SPAN_CIR_NAME;
            $csvRecord[] = $record->MTX_ZONE;
            $csvRecord[] = $record->MTX_DOMAIN;
            $csvRecord[] = $record->MTX_NSSID;
            $csvRecord[] = $record->MTX_NODE_NAME;
            $csvRecord[] = $record->MTX_ALARM_END_DATE;
            $csvRecord[] = $record->MTX_ALARM_END_TIME;
            $csvRecord[] = str_replace(['bts', 'bsc_nokia', 'bsc'], ['Strategic Site', 'BSC', 'BSC'], ($record->subtype ?? ''));
            fputcsv($csv, (array) $csvRecord);
        }

        // Close the file pointer
        fclose($csv);

        Log::debug(' ====================================================> CSV export completed and saved.');

        // Provide the file path to the user (You can also return the file path if needed)
        return response()->json([
            'message' => 'CSV file has been saved successfully.',
            'file_path' => '/csvAttech/' . $csvFileName, // Relative path
        ]);
    }

    public function E2E24HourReport(Request $request)
    {

        try {
            $this->sendE2ECsv1();
            $this->sendE2ECsv2();
        } catch (\Throwable $th) {

            \Log::error('Error while sending E2E CSV: ' . $th->getMessage(), [
                'file' => $th->getFile(),
                'line' => $th->getLine(),
                'trace' => $th->getTraceAsString()
            ]);
        }


        $alarmIds = ChildAlarms::pluck('ALARM_ID')->toArray();
        $yesterday = Carbon::yesterday()->toDateString();

        try {

            $E2Edata = MTX_Alarm::with('childAlarms')
                ->whereNotIn('id', $alarmIds)
                ->select('id', 'MTX_HPSM_TT', 'MTX_HPSM_TT_CREATION_DATE', 'json_rcvd_time', 'MTX_ALARM_START_DATE', 'MTX_ALARM_START_TIME', 'CREATED_AT', 'CREATED_BY', 'MTX_HPSM_FLAG')
                ->where('MTX_HPSM_FLAG', 'auto')
                ->whereDate('CREATED_AT', $yesterday)
                ->get();



            $alarm_wise_data = MTX_Alarm::with('childAlarms')
                ->whereNotIn('id', $alarmIds)
                ->select('rca_name', 'CATEGORY', DB::raw('COUNT(*) as tcount'))
                ->where('MTX_HPSM_FLAG', 'auto')
                ->whereDate('CREATED_AT', $yesterday)
                ->groupBy('rca_name', 'CATEGORY')
                ->get();

            // Subquery for latest calls
            $latestCalls = DB::table('call_history')
                ->select('SDTT_ID', DB::raw('MAX(created_at) as last_call_time'))
                ->groupBy('SDTT_ID');

            // Main query
            $sdtt_slareports = DB::table('call_history')
                ->joinSub($latestCalls, 'latest_calls', function ($join) {
                    $join->on('call_history.SDTT_ID', '=', 'latest_calls.SDTT_ID')
                        ->on('call_history.created_at', '=', 'latest_calls.last_call_time');
                })
                ->join('user_master', 'call_history.USER_ID', '=', 'user_master.USER_ID')
                ->leftJoin('mtx_tbl_nds_alarm as mtx_alarm', function ($join) {
                    $join->on('call_history.SDTT_ID', '=', 'mtx_alarm.MTX_UT_ID');
                })
                ->whereDate('call_history.created_at', $yesterday)
                ->select(
                    'user_master.FULL_NAME',
                    DB::raw("            
                                CASE
                                    WHEN mtx_alarm.rca_name LIKE '%AC FAIL%' 
                                         OR mtx_alarm.rca_name LIKE '%AC_FAIL%' 
                                         OR mtx_alarm.rca_name LIKE '%PAC fail%' 
                                         OR mtx_alarm.rca_name LIKE '%PAC Input%' THEN 'AC/PAC_FAIL'
                                    WHEN mtx_alarm.rca_name LIKE '%RCA: HIGH_ROOM_TEMPERATURE%' 
                                         OR mtx_alarm.rca_name LIKE '%High Room%' THEN 'HRT'
                                    WHEN mtx_alarm.rca_name LIKE '%FIRE%' THEN 'FIRE_AND_SMOKE'
                                    WHEN mtx_alarm.rca_name LIKE '%LOW_BATTERY%' 
                                         OR mtx_alarm.rca_name LIKE '%BATTERY LOW%' 
                                         OR mtx_alarm.rca_name LIKE '%LOW BATTERY%' THEN 'LOW_BATTERY'
                                    WHEN mtx_alarm.rca_name LIKE '%site_on_battery%' 
                                         OR mtx_alarm.rca_name LIKE '%system on battery%' 
                                         OR mtx_alarm.rca_name LIKE '%load on ups%' THEN 'SITE_ON_BATTERY'
                                    WHEN mtx_alarm.rca_name LIKE '%fail dg%' 
                                         OR mtx_alarm.rca_name LIKE '%dg fail%' THEN 'DG_FAILED'
                                    ELSE 'MISC'
                                END as rca_category
                            "),
                    DB::raw('COUNT(*) as total_count'),
                    DB::raw('COUNT(CASE WHEN TIMESTAMPDIFF(MINUTE, mtx_alarm.created_time, latest_calls.last_call_time) <= 20 THEN 1 END) as within_sla'),
                    DB::raw('COUNT(CASE WHEN TIMESTAMPDIFF(MINUTE, mtx_alarm.created_time, latest_calls.last_call_time) > 20 THEN 1 END) as out_of_sla')
                )
                ->groupBy('user_master.FULL_NAME', 'rca_category')
                ->orderBy('user_master.FULL_NAME', 'asc')
                ->get();

            $personWiseSLA = [];

            $categories = ['FIRE_AND_SMOKE', 'AC/PAC_FAIL', 'HRT', 'LOW_BATTERY', 'SITE_ON_BATTERY', 'DG_FAILED', 'MISC'];

            $totals = [
                'total_count' => 0,
                'within_sla' => 0,
                'out_of_sla' => 0,
                'categories' => array_fill_keys($categories, [
                    'total_count' => 0,
                    'within_sla' => 0,
                    'out_of_sla' => 0,
                ])
            ];


            foreach ($sdtt_slareports as $item) {

                $fullName = $item->FULL_NAME;
                $rcaCategory = $item->rca_category;

                if (!isset($personWiseSLA[$fullName])) {
                    $personWiseSLA[$fullName] = [];
                    foreach ($categories as $category) {
                        $personWiseSLA[$fullName][$category] = [
                            'total_count' => 0,
                            'within_sla' => 0,
                            'out_of_sla' => 0,
                        ];
                    }
                }

                $personWiseSLA[$fullName][$rcaCategory] = [
                    'total_count' => $item->total_count,
                    'within_sla' => $item->within_sla,
                    'out_of_sla' => $item->out_of_sla,
                ];

                // Update totals
                $totals['total_count'] += $item->total_count;
                $totals['within_sla'] += $item->within_sla;
                $totals['out_of_sla'] += $item->out_of_sla;
                $totals['categories'][$rcaCategory]['total_count'] += $item->total_count;
                $totals['categories'][$rcaCategory]['within_sla'] += $item->within_sla;
                $totals['categories'][$rcaCategory]['out_of_sla'] += $item->out_of_sla;
            }


            $alarm_counts = [
                'NSS' => [
                    'fireSmoke' => 0,
                    'acPAC' => 0,
                    'lowBattery' => 0,
                    'dgFailed' => 0,
                    'siteOnBattery' => 0,
                    'highRoomTemp' => 0,
                    'mscAlarm' => 0
                ],
                'BSS' => [
                    'fireSmoke' => 0,
                    'acPAC' => 0,
                    'lowBattery' => 0,
                    'dgFailed' => 0,
                    'siteOnBattery' => 0,
                    'highRoomTemp' => 0,
                    'mscAlarm' => 0
                ]
            ];


            foreach ($alarm_wise_data as $alarm) {

                $rca_name = strtolower($alarm->rca_name);
                $category = $alarm->CATEGORY;

                if (stripos($rca_name, 'ac_fail') !== false || stripos($rca_name, 'pac') !== false || stripos($rca_name, 'ac fail') !== false) {
                    $alarm_counts[$category]['acPAC'] += $alarm->tcount;
                } elseif (stripos($rca_name, 'site_on_battery') !== false || stripos($rca_name, 'system on battery') !== false || stripos($rca_name, 'load on ups') !== false) {
                    $alarm_counts[$category]['siteOnBattery'] += $alarm->tcount;
                } elseif (stripos($rca_name, 'smoke') !== false ||  stripos($rca_name, 'fire') !== false) {
                    $alarm_counts[$category]['fireSmoke'] += $alarm->tcount;
                } elseif (stripos($rca_name, 'low_battery') !== false || stripos($rca_name, 'ups low battery') !== false || stripos($rca_name, 'battery low') !== false) {
                    $alarm_counts[$category]['lowBattery'] += $alarm->tcount;
                } elseif (stripos($rca_name, 'temperature') !== false || stripos($rca_name, 'hrt_') !== false || stripos($rca_name, 'high_room') !== false) {
                    $alarm_counts[$category]['highRoomTemp'] += $alarm->tcount;
                } elseif (stripos($rca_name, 'dg_fail_to_start') !== false || stripos($rca_name, 'dg') !== false || stripos($rca_name, 'dg fail') !== false) {
                    $alarm_counts[$category]['dgFailed'] += $alarm->tcount;
                } else {
                    $alarm_counts[$category]['mscAlarm'] += $alarm->tcount;
                }
            }

            $totalCounts = [
                'NSS' => 0,
                'BSS' => 0
            ];

            // Iterate through each alarm and update the total counts
            foreach ($alarm_wise_data as $alarmCount) {

                $category = $alarmCount->CATEGORY;
                $totalCounts[$category] += $alarmCount->tcount;
            }

            $overAllAlarmwiseCount = $totalCounts['NSS'] + $totalCounts['BSS'];


            $nssCategoryCounts = MTX_Alarm::with('childAlarms')
                ->whereNotIn('id', $alarmIds)
                ->where('CATEGORY', 'NSS')
                ->whereDate('CREATED_AT', $yesterday)->count();



            $bssCategoryCounts = MTX_Alarm::with('childAlarms')
                ->whereNotIn('id', $alarmIds)
                ->where('CATEGORY', 'BSS')
                ->whereDate('CREATED_AT', $yesterday)
                ->count();



            $vendorCounts = [

                'NSS' => [
                    'nss_infra' => 0,
                    'nss-infra' => 0,
                ],
                'BSS' => [
                    'bsc_nokia' => 0,
                    'bsc'    => 0,
                    'rnc'    => 0,
                    'bts'    => 0,
                    'enodeb' => 0,
                    'sran'   => 0,
                    'gnodeb' => 0,
                    'bcf'    => 0,
                    'nrbts'  => 0
                ]
            ];


            $nssVendorAlarms = MTX_Alarm::with('childAlarms')
                ->whereNotIn('id', $alarmIds)
                ->where('CATEGORY', 'NSS')
                ->whereDate('CREATED_AT', $yesterday)
                ->get();

            foreach ($nssVendorAlarms as $alarm) {
                if (isset($vendorCounts['NSS'][$alarm->subtype])) {
                    $vendorCounts['NSS'][$alarm->subtype]++;
                }
            }

            $bssVendorAlarms = MTX_Alarm::with('childAlarms')
                ->whereNotIn('id', $alarmIds)
                ->where('CATEGORY', 'BSS')
                ->where('Sub_Category', 'BSS-Infra')
                ->whereDate('CREATED_AT', $yesterday)
                ->get();

            foreach ($bssVendorAlarms as $alarm) {


                if (isset($vendorCounts['BSS'][$alarm->subtype])) {
                    $vendorCounts['BSS'][$alarm->subtype]++;
                }
            }


            $totalCategoryCounts = $nssCategoryCounts + $bssCategoryCounts;

            // Add data rows to CSV

            $i = 0;
            $lessThanTenMinutesCount = 0;
            $greaterThanTenMinutesCount = 0;

            foreach ($E2Edata as $row) {

                //json_rcvd_minus_open_time
                $openTime = Carbon::parse($row['MTX_HPSM_TT_CREATION_DATE']);
                $createdAt = Carbon::parse($row['json_rcvd_time']);

                $diff = $openTime->diff($createdAt);
                $diffFormatted = $diff->format('%im %Ss');
                if ($row['MTX_HPSM_TT_CREATION_DATE'] && $row['json_rcvd_time']) {
                    $json_rcvd_minus_open_time = $diffFormatted;
                } else {
                    $json_rcvd_minus_open_time = "-";
                }

                //cc_create_minus_open_time E2E TIME
                $openTime = Carbon::parse($row['MTX_HPSM_TT_CREATION_DATE']);
                $createdAt = Carbon::parse($row['CREATED_AT']);
                $diff = $openTime->diff($createdAt);
                $diffFormatted = $diff->format('%im %Ss');
                if ($row['MTX_HPSM_TT_CREATION_DATE']) {
                    $cc_create_minus_open_time = $diffFormatted;
                } else {
                    $cc_create_minus_open_time = "-";
                }

                $diffMinutes = $diff->i; // Minutes part of the difference

                if ($row['MTX_HPSM_TT_CREATION_DATE']) {
                    if ($diffMinutes < 10) {
                        $lessThanTenMinutesCount++;
                    } else {
                        $greaterThanTenMinutesCount++;
                    }
                }

                //json_rcvd_minus_cc_create
                $openTime = Carbon::parse($row['CREATED_AT']);
                $createdAt = Carbon::parse($row['json_rcvd_time']);
                $diff = $openTime->diff($createdAt);
                $diffFormatted = $diff->format('%im %Ss');
                if ($row['CREATED_AT'] && $row['json_rcvd_time']) {
                    $json_rcvd_minus_cc_create = $diffFormatted;
                } else {
                    $json_rcvd_minus_cc_create = "-";
                }

                $i = $i + 1;
            }

            // E2E TTs on time ( < 10 min)
            $lessThanTenMinutesCount;

            // E2E TTs delayed ( > 10 min)
            $greaterThanTenMinutesCount;

            // % TTs on time ( < 10 min)
            $TTsOnTimeLessThanTenMin = round(($lessThanTenMinutesCount / $i) * 100, 2);


            // % TTs delayed ( > 10 min)
            $TTsOnTimeGreaterThanTenMin = round(($greaterThanTenMinutesCount / $i) * 100, 2);

            $totalSDTTS = ($lessThanTenMinutesCount + $greaterThanTenMinutesCount);

            // Total Answered and unanswered call code start
            $lastCalls = DB::table('call_history')
                ->select('SDTT_ID', DB::raw('MAX(created_at) as last_call_time'))
                ->groupBy('SDTT_ID');

            $callData = DB::table('call_history')
                ->select(
                    'person_level as Level_of_Escalation',
                    DB::raw('COUNT(*) as Total_Calls'),
                    DB::raw('SUM(CASE WHEN event = "Connected" THEN 1 ELSE 0 END) as Answered_Calls'),
                    DB::raw('SUM(CASE WHEN event IS NULL THEN 1 ELSE 0 END) as Unanswered_Calls')
                )
                ->whereDate('created_at', $yesterday)
                ->where('is_just_spoke', 0)
                ->groupBy('person_level');

            // Query for total row
            $totalData = DB::table('call_history')
                ->select(
                    DB::raw('"Total" as Level_of_Escalation'),
                    DB::raw('COUNT(*) as Total_Calls'),
                    DB::raw('SUM(CASE WHEN event = "Connected" THEN 1 ELSE 0 END) as Answered_Calls'),
                    DB::raw('SUM(CASE WHEN event IS NULL THEN 1 ELSE 0 END) as Unanswered_Calls')
                )
                ->whereDate('created_at', $yesterday)
                ->where('is_just_spoke', 0);

            // Combine queries using `unionAll`
            $totalCalls = $callData->unionAll($totalData)
                ->orderByRaw('FIELD(Level_of_Escalation, "L1", "L2", "L3", "L4", "L5", "L6", "L7", "L8", "L9","L10","L11", "Total")')
                ->get();


            $subject = "CloudCatch - MTX SmartDesk - E2E TT Journey Performance -  $yesterday";

            $to = "deepak.varshney@vodafoneidea.com,Jitendra.Swarnkar@vodafoneidea.com,bijay.gupta@vodafoneidea.com,pratyush.srivastava@vodafoneidea.com,srinivasan.ramakrishnan@vodafoneidea.com,mtx.smartdesk@vodafoneidea.com,prakash.kumar@cloudcatch.co,amishra@cloudcatch.co,neha.kulkarni@cloudcatch.co,vinay.mishra@cloudcatch.co,pulin.mishra@cloudcatch.co,shireesh.gupta@vodafoneidea.com,ankur.gupta2@vodafoneidea.com,jeyamurugan.u@vodafoneidea.com";

            $cc = "mtx.smartdesk@vodafoneidea.com,prakash.kumar@cloudcatch.co,cloudcatch24x7@gmail.com,aakruti.bhutkar@cloudcatch.co";

            // $to = "aakruti.bhutkar@cloudcatch.co";        
            // $cc = "aakruti.bhutkar@cloudcatch.co";

            // ---------------- Download link ----------- //
            // <a href="https://smartdesk-2.vodafoneidea.com/apimtx/api/e2eReport/download?source=DB">Download details!</a>
            $mail_content = '
            <html>
            <head>
                <style>
                    /* Define your inline CSS styles here */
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
                </style>
            </head>

            <body>
                <div class="container">
                    <div class="teambg">
                        <h1>Hello Stakeholders, <br>
                        Summary for Yesterday.
                        </h1>
                    </div>
                    <table>
                        <thead>
                            <tr>
                                <th colspan="6" class="firstHeader">Total (' . $totalCategoryCounts . ') = DB (' . $totalCategoryCounts . ')</th>
                            </tr>
                            <tr>
                                <th colspan="6" class="firstHeader">E2E Auto TTs - Timeline Performance Summary</th>
                            </tr>

                            <tr class="tt-details">
                                <th>S/N</th>
                                <th>Total TTs</th>
                                <th>E2E TTs On-Time <br> (< 10 min)</th>
                                <th>E2E TTs delayed <br> (> 10 min)</th>
                                <th>% TTs On-Time <br> (< 10 min)</th>
                                <th>% TTs delayed <br> (> 10 min)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>1</td>
                                <td>' . $totalSDTTS . '</td>
                                <td>' . $lessThanTenMinutesCount . '</td>
                                <td>' . $greaterThanTenMinutesCount . '</td>
                                <td>' . $TTsOnTimeLessThanTenMin . ' %</td>
                                <td>' . $TTsOnTimeGreaterThanTenMin . ' %</td>
                            </tr>
                        </tbody>
                    </table>

                    <br/>

                    <table>

                        <tr class="firstHeader">
                            <th>SDTT Qualified (DB- ' . $totalCategoryCounts . ')</th>
                            <th>SDTT Count</th>
                            <th colspan="2">TT Details</th>
                        </tr>
                        <tr>
                            <td>MTX</td>
                            <td>' . $nssCategoryCounts . '</td>
                            <td>Nss_Infra</td>
                            <td>' . $vendorCounts['NSS']['nss_infra'] + $vendorCounts['NSS']['nss-infra'] . '</td>
                        </tr>

                        <tr>
                            <td rowspan="6">BSS</td>
                            <td rowspan="6">' . $bssCategoryCounts . '</td>
                            <td>BSC</td>
                            <td>' . $vendorCounts['BSS']['bsc'] + $vendorCounts['BSS']['bsc_nokia'] . '</td>
                        </tr>

                        <tr>
                            <td>BTS</td>
                            <td>' . $vendorCounts['BSS']['bts'] . '</td>
                        </tr>

                        <tr>

                            <td>ENODEB</td>
                            <td>' . $vendorCounts['BSS']['enodeb'] . '</td>
                        </tr>

                        <tr>
                            <td>GNODEB</td>
                            <td>' . $vendorCounts['BSS']['gnodeb'] . '</td>
                        </tr>

                        <tr>
                            <td>SRAN</td>
                            <td>' . $vendorCounts['BSS']['sran'] . '</td>
                        </tr>

                        <tr>
                            <td>BCF</td>
                            <td>' . $vendorCounts['BSS']['bcf'] . '</td>
                        </tr>
                        
                
                        <tr class="tt-details">
                            <td colspan="3">Total</td>
                            <td>' . $totalCategoryCounts . '<br/></td>
                        </tr>

                    </table>


                    <br/>

                    <table>
                        <thead>
                            <tr class="firstHeader">
                                <th colspan="9">Alarm wise SDTT (' . $overAllAlarmwiseCount . ')</th>
                            </tr>

                            <tr class="tt-details">
                                <th>S/N</th>
                                <th>Category</th>
                                <th>Fire & Smoke</th>
                                <th>AC/PAC Fail</th>
                                <th>HRT</th>
                                <th>Low Battery</th>
                                <th>Site on Battery</th>
                                <th>DG Failed</th>
                                <th>Misc Alarm</th>
                            </tr>
                        </thead>
                        <tbody>';

            $sn = 1;

            foreach ($alarm_counts as $category => $counts) {

                $category = $category == 'NSS' ? 'MTX' : $category;

                $mail_content .= '<tr>
                                                <td>' . $sn++ . '</td>
                                                <td>' . $category . '</td>
                                                <td>' . $counts['fireSmoke'] . '</td>
                                                <td>' . $counts['acPAC'] . '</td>
                                                <td>' . $counts['highRoomTemp'] . '</td>
                                                <td>' . $counts['lowBattery'] . '</td>
                                                <td>' . $counts['siteOnBattery'] . '</td>
                                                <td>' . $counts['dgFailed'] . '</td>
                                                <td>' . $counts['mscAlarm'] . '</td>
                                            </tr>';
            }

            $mail_content .= '</tbody>
                    </table>';

            $mail_content .= '<br/>';

            $mail_content .= '<table>
                        <thead>
                            <tr class="firstHeader">
                                <th colspan="9">Deskwise SLA Report</th>
                            </tr>
                            <tr class="tt-details">
                                <th>S/N</th>
                                <th>User Name</th>
                                <th>Fire & Smoke</th>
                                <th>AC/PAC Fail</th>
                                <th>HRT</th>
                                <th>Low Battery</th>
                                <th>Site on Battery</th>
                                <th>DG Failed</th>
                                <th>Misc Alarm</th>
                            </tr>
                        </thead>
                        <tbody>';

            $sn = 1;
            $totalSDTTDeskwise = 0;
            $totalSDTTWithinSLA = 0;
            $totalSDTTOutOfSLA = 0;
            foreach ($personWiseSLA as $fullName => $sla) {

                $mail_content .= '<tr>
                                    <td>' . $sn++ . '</td>
                                    <td>' . $fullName . '</td>';
                foreach ($categories as $category) {

                    $mail_content .= '<td>' . $sla[$category]['within_sla'] . ' / ' . $sla[$category]['total_count'] . '</td>';
                }

                $mail_content .= '</tr>';
            }


            $mail_content .= '<tr>
                                <td colspan="2">Total</td>';
            foreach ($categories as $category) {
                $mail_content .= '<td>' . $totals['categories'][$category]['within_sla'] . ' / ' . $totals['categories'][$category]['total_count'] . '</td>';

                $totalSDTTDeskwise += $totals['categories'][$category]['total_count'];
                $totalSDTTWithinSLA += $totals['categories'][$category]['within_sla'];
                $totalSDTTOutOfSLA += $totals['categories'][$category]['out_of_sla'];
            }
            $mail_content .= '</tr>';

            $mail_content .= '<tr class="tt-details">
                                <td colspan="3">Overall SDTT: ' . $totalSDTTDeskwise . '<br/></td>

                                <td colspan="3"> With in SLA: ' . $totalSDTTWithinSLA . '<br/></td>

                                <td colspan="3"> Out of SLA: ' . $totalSDTTOutOfSLA . '<br/></td>
                            </tr>';

            $mail_content .= '</tbody>
                    </table>

                    <br/>';

            $mail_content .= '
                    <table border="1">
                        <thead>
                            <tr class="firstHeader">
                                <th colspan="4">Call Statistics</th>
                            </tr>
                            <tr class="tt-details">
                                <th>Escalation Level</th>
                                <th>Attempts</th>
                                <th>Answered</th>
                                <th>Unanswered</th>
                            </tr>
                        </thead>
                        <tbody>';

            foreach ($totalCalls as $callRow) {
                $mail_content .= '<tr class="tt-details">
                        <td>' . $callRow->Level_of_Escalation . '</td>
                        <td>' . $callRow->Total_Calls . '</td>
                        <td>' . $callRow->Answered_Calls . '</td>
                        <td>' . $callRow->Unanswered_Calls . '</td>
                    </tr>';
            }

            $mail_content1 = '<tr class="tt-details">
                            <td>' . $totalCategoryCounts . '<br/><a href="https://smartdesk-2.vodafoneidea.com/apimtx/api/answered-unanswered-calls2/' . $yesterday . '">Download details!</a></td>
                        </tr></tbody>
                    </table>';
            $mail_content .= '<tr class="tt-details">
                           
                        </tr></tbody>
                    </table>';


            $mail_content .= '<p>
                    <br/><br>Regards,<br/>
                    CloudCatch MTX SmartDesk SNOC Team
                    <br/>Note – This is a system-generated mail. Do not reply.</p>
                </div>
            </body>
            </html>';

            //$response = CustomHelpers::sendMailWithFileAttach($to, $cc, $subject, $mail_content, 'E2E_TT.csv, Call_Record.csv');

            $response = CustomHelpers::sendMailWithFileAttach(
                $to,
                $cc,
                $subject,
                $mail_content,
                'E2E_TT_' . date('Y-m-d') . '.csv, Call_Record.csv'
            );



            return response($mail_content);
        } catch (\Throwable $th) {
            Log::debug('ERROR IN E2E 24HOUR REPORT MAIL SENT: ' . $th->getMessage());
            dd($th->getMessage());
        }
    }


    public function sendE2ECsv1()
    {

        // Fetch all detailed records
        $yesterday = date('Y-m-d', strtotime('-1 day'));

        // $alarmIds = ChildAlarms::pluck('ALARM_ID')->toArray();

        $detailedRecords = MTX_Alarm::with('childAlarms')->whereDate('CREATED_AT', $yesterday)->get();


        // Set the path to store the CSV
        $csvDirectory = public_path('csvAttech');

        // Check if the directory exists, create it if not
        if (!is_dir($csvDirectory)) {
            mkdir($csvDirectory, 0755, true); // Create the directory if it doesn't exist
        }

        // Set the filename with the current date and time
        $csvFileName = 'E2E_TT_' . date('Y-m-d') . '.csv';



        $csvFilePath = $csvDirectory . DIRECTORY_SEPARATOR . $csvFileName;

        // Open the file for writing
        $csv = fopen($csvFilePath, 'w');

        // Write the header row to the CSV file
        fputcsv($csv, [
            'S/N',
            'HPSM TT',
            'HPSM TT CREATION DATE',
            'HPSM TT CREATION TIME',
            'ALARM START DATE',
            'ALARM START TIME',
            'SPAN CIR NAME',
            'ZONE',
            'DOMAIN',
            'NSSID',
            'NODE NAME',
            'ALARM END DATE',
            'ALARM END TIME',
            'subtype',
            'Bunch TT'
        ]);

        // Iterate over the detailed records and write each record to the CSV file
        $counter = 1;
        foreach ($detailedRecords as $record) {
            $csvRecord = [];
            // Add the serial number (S/N)
            $csvRecord[] = $counter++;

            // Write each field value to the CSV record as it is (no modification needed)
            $csvRecord[] = $record->MTX_HPSM_TT;
            $csvRecord[] = $record->MTX_HPSM_TT_CREATION_DATE;
            $csvRecord[] = $record->MTX_HPSM_TT_CREATION_TIME;
            $csvRecord[] = $record->MTX_ALARM_START_DATE;
            $csvRecord[] = $record->MTX_ALARM_START_TIME;
            $csvRecord[] = $record->MTX_SPAN_CIR_NAME;
            $csvRecord[] = $record->MTX_ZONE;
            $csvRecord[] = $record->MTX_DOMAIN;
            $csvRecord[] = $record->MTX_NSSID;
            $csvRecord[] = $record->MTX_NODE_NAME;
            $csvRecord[] = $record->MTX_ALARM_END_DATE;
            $csvRecord[] = $record->MTX_ALARM_END_TIME;
            $csvRecord[] = str_replace(['bts', 'bsc_nokia', 'bsc'], ['Strategic Site', 'BSC', 'BSC'], ($record->subtype ?? ''));
            $csvRecord[] = $record->IS_BUNCH_TT == 'NO' ? 'Parent' : 'Child';
            fputcsv($csv, (array) $csvRecord);
        }

        // Close the file pointer
        fclose($csv);

        Log::debug(' ====================================================> CSV export completed and saved.');

        // Provide the file path to the user (You can also return the file path if needed)
        return response()->json([
            'message' => 'CSV file has been saved successfully.',
            'file_path' => '/csvAttech/' . $csvFileName, // Relative path
        ]);
    }

    public function sendE2ECsv2()
    {
        $yesterday = Carbon::yesterday()->toDateString();

        try {

            $subquery = DB::table('call_history')
                ->select('SDTT_ID', 'person_level', DB::raw('MAX(CAST(call_duration AS UNSIGNED)) as max_duration'))
                ->whereNotNull('call_duration')
                ->where('call_duration', '!=', '')
                ->whereDate('created_at', $yesterday)
                ->whereRaw('CAST(call_duration AS UNSIGNED) > 0')
                ->groupBy('SDTT_ID', 'person_level');

            $finalResult = DB::table('call_history as ch')
                ->joinSub($subquery, 'max_calls', function ($join) {
                    $join->on('ch.SDTT_ID', '=', 'max_calls.SDTT_ID')
                        ->on('ch.person_level', '=', 'max_calls.person_level')
                        ->on(DB::raw('CAST(ch.call_duration AS UNSIGNED)'), '=', 'max_calls.max_duration');
                })
                ->leftJoin('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
                ->join('user_master', 'ch.USER_ID', '=', 'user_master.USER_ID')
                //->join('tbl_esclation_matrix', 'mtx.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
                ->select('ch.call_history_id', 'ch.SDTT_ID', 'ch.call_id', 'ch.caller_number', 'ch.caller_name', 'ch.call_duration', 'ch.B_PARTY_CALL_DURATION', 'ch.rec_url2', 'ch.person_level', 'ch.created_at as callStart', 'ch.HPSM_TT', 'mtx.rca_name', 'mtx.MTX_NODE_NAME', 'mtx.MTX_ALARM_START_TIME', 'mtx.MTX_ALARM_START_DATE', 'mtx.MTX_HPSM_TT_CREATION_DATE', 'mtx.MTX_ALARM_END_TIME', 'mtx.CREATED_AT', 'user_master.USER_ID', 'user_master.USER_NAME', 'user_master.FULL_NAME', 'mtx.MTX_NSSID', 'mtx.MTX_SPAN_CIR_NAME')->get();
        } catch (\Throwable $e) {

            dd(
                'message',
                $e->getMessage(),            // Error message
                'file',
                $e->getFile(),                  // File where the error occurred
                'line',
                $e->getLine(),                  // Line number where the error occurred
                'code',
                $e->getCode(),                  // Error code
                'trace',
                $e->getTraceAsString(),        // Stack trace
            );
        }

        try {

            $result = [];
            $i_number = 1;
            foreach ($finalResult as $item) {
                try {
                    $item->SDTT_ID_index = $i_number++;

                    $result[$item->SDTT_ID_index] = [
                        'HPSM_TT' => $item->HPSM_TT ?? '',
                        'SDTT_ID' => $item->SDTT_ID,
                        'rca_name' => $item->rca_name ?? '',
                        'MTX_NSSID' => $item->MTX_NSSID ?? '',
                        'MTX_NODE_NAME' => $item->MTX_NODE_NAME ?? '',
                        //'SITE_TYPE' => $item->SITE_TYPE ?? '',
                        'MTX_SPAN_CIR_NAME' => $item->MTX_SPAN_CIR_NAME ?? '',
                        'MTX_ALARM_START_TIME' => $item->MTX_ALARM_START_TIME ?? '',
                        'MTX_ALARM_START_DATE' => $item->MTX_ALARM_START_DATE ?? '',
                        'MTX_HPSM_TT_CREATION_DATE' => $item->MTX_HPSM_TT_CREATION_DATE ?? '',
                        'MTX_UT_Date' => $item->CREATED_AT ?? '',
                        'MTX_ALARM_END_TIME' => $item->MTX_ALARM_END_TIME ?? '',
                        'caller_name' => $item->FULL_NAME,
                        'L_P_1_Name' => $item->caller_name,
                        'L_P_1_L_C_A_T' => '',
                        'L_P_1_C_S' => '',
                        'L_P_1_C_D' => '',
                        'L_P_2_Name' => '',
                        'L_P_2_L_C_A_T' => '',
                        'L_P_2_C_S' => '',
                        'L_P_2_C_D' => '',
                        'L_P_3_Name' => '',
                        'L_P_3_L_C_A_T' => '',
                        'L_P_3_C_S' => '',
                        'L_P_3_C_D' => '',
                        'L_P_4_Name' => '',
                        'L_P_4_L_C_A_T' => '',
                        'L_P_4_C_S' => '',
                        'L_P_4_C_D' => '',
                        'L_P_5_Name' => '',
                        'L_P_5_L_C_A_T' => '',
                        'L_P_5_C_S' => '',
                        'L_P_5_C_D' => '',
                        'L_P_6_Name' => '',
                        'L_P_6_L_C_A_T' => '',
                        'L_P_6_C_S' => '',
                        'L_P_6_C_D' => '',
                        'L_P_7_Name' => '',
                        'L_P_7_L_C_A_T' => '',
                        'L_P_7_C_S' => '',
                        'L_P_7_C_D' => '',
                        'L_P_8_Name' => '',
                        'L_P_8_L_C_A_T' => '',
                        'L_P_8_C_S' => '',
                        'L_P_8_C_D' => '',
                        'L_P_9_Name' => '',
                        'L_P_9_L_C_A_T' => '',
                        'L_P_9_C_S' => '',
                        'L_P_9_C_D' => '',
                        'L_P_10_Name' => '',
                        'L_P_10_L_C_A_T' => '',
                        'L_P_10_C_S' => '',
                        'L_P_10_C_D' => '',
                        'L_P_11_Name' => '',
                        'L_P_11_L_C_A_T' => '',
                        'L_P_11_C_S' => '',
                        'L_P_11_C_D' => '',
                        'skip_person' => 0,
                    ];

                    switch ($item->person_level) {

                        case 'L1':
                            $result[$item->SDTT_ID_index]['L_P_1_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_1_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_1_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_1_C_D'] = $item->call_duration;
                            break;
                        case 'L2':
                            $result[$item->SDTT_ID_index]['L_P_2_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_2_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_2_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_2_C_D'] = $item->call_duration;
                            break;
                        case 'L3':
                            $result[$item->SDTT_ID_index]['L_P_3_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_3_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_3_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_3_C_D'] = $item->call_duration;
                            break;

                        case 'L4':
                            $result[$item->SDTT_ID_index]['L_P_4_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_4_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_4_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_4_C_D'] = $item->call_duration;
                            break;
                        case 'L5':
                            $result[$item->SDTT_ID_index]['L_P_5_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_5_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_5_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_5_C_D'] = $item->call_duration;
                            break;
                        case 'L6':
                            $result[$item->SDTT_ID_index]['L_P_6_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_6_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_6_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_6_C_D'] = $item->call_duration;
                            break;

                        case 'L7':
                            $result[$item->SDTT_ID_index]['L_P_7_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_7_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_7_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_7_C_D'] = $item->call_duration;
                            break;
                        case 'L8':
                            $result[$item->SDTT_ID_index]['L_P_8_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_8_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_8_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_8_C_D'] = $item->call_duration;
                            break;

                        case 'L9':
                            $result[$item->SDTT_ID_index]['L_P_9_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_9_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_9_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_9_C_D'] = $item->call_duration;
                            break;

                        case 'L10':
                            $result[$item->SDTT_ID_index]['L_P_10_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_10_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_10_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_10_C_D'] = $item->call_duration;
                            break;

                        case 'L11':
                            $result[$item->SDTT_ID_index]['L_P_11_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_11_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_11_C_S'] = empty($item->call_duration) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_11_C_D'] = $item->call_duration;
                            break;
                    }
                } catch (\Throwable $e) {

                    dd(
                        'message',
                        $e->getMessage(),            // Error message
                        'file',
                        $e->getFile(),                  // File where the error occurred
                        'line',
                        $e->getLine(),                  // Line number where the error occurred
                        'code',
                        $e->getCode(),                  // Error code
                        'trace',
                        $e->getTraceAsString(),        // Stack trace
                    );
                }
            }

            $allData = array_values($result);

            // Step 1: Group by HPSM_TT
            foreach ($allData as $record) {
                $tt = $record['SDTT_ID'];
                if (!isset($grouped[$tt])) {
                    $grouped[$tt] = [];
                }
                $grouped[$tt][] = $record;
            }

            $final = [];

            // Step 2: Merge each group
            foreach ($grouped as $records) {
                $base = $records[0]; // Start with the first record
                $personIndex = 1;
                $callDuration = [];

                // Clear all person fields from base
                foreach (range(1, 11) as $i) {
                    foreach (['Name', 'L_C_A_T', 'C_S', 'C_D'] as $suffix) {
                        $base["L_P_{$i}_{$suffix}"] = '';
                    }
                }

                // Step 3: Merge persons uniquely
                foreach ($records as $record) {
                    for ($i = 1; $i <= 11; $i++) {
                        $callRaw = $record["L_P_{$i}_C_D"] ?? '';
                        $call = strtolower(trim($callRaw));
                        if ($call && !in_array($call, $callDuration)) {
                            // Use the level number (i) directly as the position
                            $base["L_P_{$i}_Name"] = $record["L_P_{$i}_Name"] ?? '';
                            $base["L_P_{$i}_L_C_A_T"] = $record["L_P_{$i}_L_C_A_T"] ?? '';
                            $base["L_P_{$i}_C_S"] = $record["L_P_{$i}_C_S"] ?? '';
                            $base["L_P_{$i}_C_D"] = $record["L_P_{$i}_C_D"] ?? '';
                            $callDuration[] = $call;
                        }
                    }
                }

                $final[] = $base;
            }

            $allData = $final;

            // Set the path to store the CSV
            $csvDirectory = public_path('csvAttech');

            // Check if the directory exists, create it if not
            if (!is_dir($csvDirectory)) {
                mkdir($csvDirectory, 0755, true); // Create the directory if it doesn't exist
            }

            // Set the filename with the current date and time
            $csvFileName = 'Call_Record.csv';


            $csvFilePath = $csvDirectory . DIRECTORY_SEPARATOR . $csvFileName;

            // Open the file for writing
            $csv = fopen($csvFilePath, 'w');
            $sn = 1;
            fputcsv($csv, [
                'SN',
                'HPSM_TT',
                'SDTT_ID',
                'Alarm Type',
                'NSS ID',
                'Node Name',
                // 'Site Type',
                'Circle',
                'DT Start',
                'HPSM_TT Open',
                'MTX UT Date',
                'DT End',
                'Person Name',
                'L1 Name',
                'L1 Call Attempt Time',
                'L1 Call Status',
                'L1 Call Duration',
                'L2 Name',
                'L2 Call Attempt Time',
                'L2 Call Status',
                'L2 Call Duration',
                'L3 Name',
                'L3 Call Attempt Time',
                'L3 Call Status',
                'L3 Call Duration',
                'L4 Name',
                'L4 Call Attempt Time',
                'L4 Call Status',
                'L4 Call Duration',
                'L5 Name',
                'L5 Call Attempt Time',
                'L5 Call Status',
                'L5 Call Duration',
                'L6 Name',
                'L6 Call Attempt Time',
                'L6 Call Status',
                'L6 Call Duration',
                'L7 Name',
                'L7 Call Attempt Time',
                'L7 Call Status',
                'L7 Call Duration',
                'L8 Name',
                'L8 Call Attempt Time',
                'L8 Call Status',
                'L8 Call Duration',
                'L9 Name',
                'L9 Call Attempt Time',
                'L9 Call Status',
                'L9 Call Duration',
                'L10 Name',
                'L10 Call Attempt Time',
                'L10 Call Status',
                'L10 Call Duration',
                'L11 Name',
                'L11 Call Attempt Time',
                'L11 Call Status',
                'L11 Call Duration',
            ]);

            foreach ($allData as  $row) {

                $csvRecord = [];
                $csvRecord[] =  $sn++;
                $csvRecord[] = $row['SDTT_ID'];
                $csvRecord[] = $row['HPSM_TT'];
                $csvRecord[] = $row['rca_name'];
                $csvRecord[] = $row['MTX_NSSID'];
                $csvRecord[] = $row['MTX_NODE_NAME'];
                // $csvRecord[]= $row['SITE_TYPE'];
                $csvRecord[] = $row['MTX_SPAN_CIR_NAME'];
                $csvRecord[] = $row['MTX_ALARM_START_TIME'];
                $csvRecord[] = $row['MTX_HPSM_TT_CREATION_DATE'];
                $csvRecord[] = $row['MTX_UT_Date'];
                $csvRecord[] = $row['MTX_ALARM_END_TIME'];
                $csvRecord[] = $row['caller_name'];
                $csvRecord[] = $row['L_P_1_Name'];
                $csvRecord[] = $row['L_P_1_L_C_A_T'];
                $csvRecord[] = $row['L_P_1_C_S'];
                $csvRecord[] = $row['L_P_1_C_D'];
                $csvRecord[] = $row['L_P_2_Name'];
                $csvRecord[] = $row['L_P_2_L_C_A_T'];
                $csvRecord[] = $row['L_P_2_C_S'];
                $csvRecord[] = $row['L_P_2_C_D'];
                $csvRecord[] = $row['L_P_3_Name'];
                $csvRecord[] = $row['L_P_3_L_C_A_T'];
                $csvRecord[] = $row['L_P_3_C_S'];
                $csvRecord[] = $row['L_P_3_C_D'];
                $csvRecord[] = $row['L_P_4_Name'];
                $csvRecord[] = $row['L_P_4_L_C_A_T'];
                $csvRecord[] = $row['L_P_4_C_S'];
                $csvRecord[] = $row['L_P_4_C_D'];
                $csvRecord[] = $row['L_P_5_Name'];
                $csvRecord[] = $row['L_P_5_L_C_A_T'];
                $csvRecord[] = $row['L_P_5_C_S'];
                $csvRecord[] = $row['L_P_5_C_D'];
                $csvRecord[] = $row['L_P_6_Name'];
                $csvRecord[] = $row['L_P_6_L_C_A_T'];
                $csvRecord[] = $row['L_P_6_C_S'];
                $csvRecord[] = $row['L_P_6_C_D'];
                $csvRecord[] = $row['L_P_7_Name'];
                $csvRecord[] = $row['L_P_7_L_C_A_T'];
                $csvRecord[] = $row['L_P_7_C_S'];
                $csvRecord[] = $row['L_P_7_C_D'];
                $csvRecord[] = $row['L_P_8_Name'];
                $csvRecord[] = $row['L_P_8_L_C_A_T'];
                $csvRecord[] = $row['L_P_8_C_S'];
                $csvRecord[] = $row['L_P_8_C_D'];
                $csvRecord[] = $row['L_P_9_Name'];
                $csvRecord[] = $row['L_P_9_L_C_A_T'];
                $csvRecord[] = $row['L_P_9_C_S'];
                $csvRecord[] = $row['L_P_9_C_D'];
                $csvRecord[] = $row['L_P_10_Name'];
                $csvRecord[] = $row['L_P_10_L_C_A_T'];
                $csvRecord[] = $row['L_P_10_C_S'];
                $csvRecord[] = $row['L_P_10_C_D'];
                $csvRecord[] = $row['L_P_11_Name'];
                $csvRecord[] = $row['L_P_11_L_C_A_T'];
                $csvRecord[] = $row['L_P_11_C_S'];
                $csvRecord[] = $row['L_P_11_C_D'];


                fputcsv($csv, $csvRecord);
            }

            // 4) Close file pointer
            fclose($csv);

            // Provide the file path to the user (You can also return the file path if needed)
            return response()->json([
                'message' => 'CSV file has been saved successfully.',
                'file_path' => '/csvAttech/' . $csvFileName, // Relative path
            ]);
        } catch (Exception $ex) {
            return $this->commonController->response('failed', $ex->getMessage(), [], 500);
        }
    }


    public function downloadAnsweredUnansweredCalls(Request $request)
    {
        $yesterday = Carbon::yesterday()->toDateString();

        try {

            $subquery = DB::table('call_history')
                ->select('SDTT_ID', 'person_level', DB::raw('MAX(CAST(call_duration AS UNSIGNED)) as max_duration'))
                ->whereNotNull('call_duration')
                ->where('call_duration', '!=', '')
                ->whereDate('created_at', $yesterday)
                ->whereRaw('CAST(call_duration AS UNSIGNED) > 0')
                ->groupBy('SDTT_ID', 'person_level');

            $finalResult = DB::table('call_history as ch')
                ->joinSub($subquery, 'max_calls', function ($join) {
                    $join->on('ch.SDTT_ID', '=', 'max_calls.SDTT_ID')
                        ->on('ch.person_level', '=', 'max_calls.person_level')
                        ->on(DB::raw('CAST(ch.call_duration AS UNSIGNED)'), '=', 'max_calls.max_duration');
                })
                ->leftJoin('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
                ->join('user_master', 'ch.USER_ID', '=', 'user_master.USER_ID')
                ->select('ch.call_history_id', 'ch.SDTT_ID', 'ch.call_id', 'ch.caller_number', 'ch.caller_name', 'ch.call_duration', 'ch.B_PARTY_CALL_DURATION', 'ch.rec_url2', 'ch.person_level', 'ch.created_at as callStart', 'ch.HPSM_TT', 'mtx.rca_name', 'mtx.MTX_NODE_NAME', 'mtx.MTX_ALARM_START_TIME', 'mtx.MTX_ALARM_START_DATE', 'mtx.MTX_HPSM_TT_CREATION_DATE', 'mtx.MTX_ALARM_END_TIME', 'mtx.CREATED_AT', 'user_master.USER_ID', 'user_master.USER_NAME', 'user_master.FULL_NAME')->get();
        } catch (\Throwable $e) {

            dd(
                'message',
                $e->getMessage(),            // Error message
                'file',
                $e->getFile(),                  // File where the error occurred
                'line',
                $e->getLine(),                  // Line number where the error occurred
                'code',
                $e->getCode(),                  // Error code
                'trace',
                $e->getTraceAsString(),        // Stack trace
            );
        }

        try {

            $result = [];
            $i_number = 1;
            foreach ($finalResult as $item) {
                try {
                    $item->SDTT_ID_index = $i_number++;

                    $result[$item->SDTT_ID_index] = [
                        'HPSM_TT' => $item->HPSM_TT ?? '',
                        'SDTT_ID' => $item->SDTT_ID,
                        'rca_name' => $item->rca_name ?? '',
                        'MTX_NODE_NAME' => $item->MTX_NODE_NAME ?? '',
                        'MTX_ALARM_START_TIME' => $item->MTX_ALARM_START_TIME ?? '',
                        'MTX_ALARM_START_DATE' => $item->MTX_ALARM_START_DATE ?? '',
                        'MTX_HPSM_TT_CREATION_DATE' => $item->MTX_HPSM_TT_CREATION_DATE ?? '',
                        'MTX_UT_Date' => $item->CREATED_AT ?? '',
                        'MTX_ALARM_END_TIME' => $item->MTX_ALARM_END_TIME ?? '',
                        'caller_name' => $item->FULL_NAME,
                        'L_P_1_Name' => $item->caller_name,
                        'L_P_1_L_C_A_T' => '',
                        'L_P_1_C_S' => '',
                        'L_P_1_C_D' => '',
                        'L_P_2_Name' => '',
                        'L_P_2_L_C_A_T' => '',
                        'L_P_2_C_S' => '',
                        'L_P_2_C_D' => '',
                        'L_P_3_Name' => '',
                        'L_P_3_L_C_A_T' => '',
                        'L_P_3_C_S' => '',
                        'L_P_3_C_D' => '',
                        'L_P_4_Name' => '',
                        'L_P_4_L_C_A_T' => '',
                        'L_P_4_C_S' => '',
                        'L_P_4_C_D' => '',
                        'L_P_5_Name' => '',
                        'L_P_5_L_C_A_T' => '',
                        'L_P_5_C_S' => '',
                        'L_P_5_C_D' => '',
                        'L_P_6_Name' => '',
                        'L_P_6_L_C_A_T' => '',
                        'L_P_6_C_S' => '',
                        'L_P_6_C_D' => '',
                        'L_P_7_Name' => '',
                        'L_P_7_L_C_A_T' => '',
                        'L_P_7_C_S' => '',
                        'L_P_7_C_D' => '',
                        'L_P_8_Name' => '',
                        'L_P_8_L_C_A_T' => '',
                        'L_P_8_C_S' => '',
                        'L_P_8_C_D' => '',
                        'L_P_9_Name' => '',
                        'L_P_9_L_C_A_T' => '',
                        'L_P_9_C_S' => '',
                        'L_P_9_C_D' => '',
                        'L_P_10_Name' => '',
                        'L_P_10_L_C_A_T' => '',
                        'L_P_10_C_S' => '',
                        'L_P_10_C_D' => '',
                        'L_P_11_Name' => '',
                        'L_P_11_L_C_A_T' => '',
                        'L_P_11_C_S' => '',
                        'L_P_11_C_D' => '',
                        'skip_person' => 0,
                    ];

                    switch ($item->person_level) {

                        case 'L1':
                            $result[$item->SDTT_ID_index]['L_P_1_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_1_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_1_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_1_C_D'] = $item->call_duration;
                            break;
                        case 'L2':
                            $result[$item->SDTT_ID_index]['L_P_2_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_2_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_2_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_2_C_D'] = $item->call_duration;
                            break;
                        case 'L3':
                            $result[$item->SDTT_ID_index]['L_P_3_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_3_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_3_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_3_C_D'] = $item->call_duration;
                            break;

                        case 'L4':
                            $result[$item->SDTT_ID_index]['L_P_4_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_4_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_4_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_4_C_D'] = $item->call_duration;
                            break;
                        case 'L5':
                            $result[$item->SDTT_ID_index]['L_P_5_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_5_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_5_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_5_C_D'] = $item->call_duration;
                            break;
                        case 'L6':
                            $result[$item->SDTT_ID_index]['L_P_6_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_6_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_6_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_6_C_D'] = $item->call_duration;
                            break;

                        case 'L7':
                            $result[$item->SDTT_ID_index]['L_P_7_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_7_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_7_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_7_C_D'] = $item->call_duration;
                            break;
                        case 'L8':
                            $result[$item->SDTT_ID_index]['L_P_8_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_8_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_8_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_8_C_D'] = $item->call_duration;
                            break;

                        case 'L9':
                            $result[$item->SDTT_ID_index]['L_P_9_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_9_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_9_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_9_C_D'] = $item->call_duration;
                            break;

                        case 'L10':
                            $result[$item->SDTT_ID_index]['L_P_10_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_10_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_10_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_10_C_D'] = $item->call_duration;
                            break;

                        case 'L11':
                            $result[$item->SDTT_ID_index]['L_P_11_Name'] = $item->caller_name;
                            $result[$item->SDTT_ID_index]['L_P_11_L_C_A_T'] = $item->callStart;
                            $result[$item->SDTT_ID_index]['L_P_11_C_S'] = empty($item->rec_url2) ? 'Un-Answered' : 'Answered';
                            $result[$item->SDTT_ID_index]['L_P_11_C_D'] = $item->call_duration;
                            break;
                    }
                } catch (\Throwable $e) {

                    dd(
                        'message',
                        $e->getMessage(),            // Error message
                        'file',
                        $e->getFile(),                  // File where the error occurred
                        'line',
                        $e->getLine(),                  // Line number where the error occurred
                        'code',
                        $e->getCode(),                  // Error code
                        'trace',
                        $e->getTraceAsString(),        // Stack trace
                    );
                }
            }

            $allData = array_values($result);

            // Step 1: Group by HPSM_TT
            foreach ($allData as $record) {
                $tt = $record['SDTT_ID'];
                if (!isset($grouped[$tt])) {
                    $grouped[$tt] = [];
                }
                $grouped[$tt][] = $record;
            }

            $final = [];

            // Step 2: Merge each group
            foreach ($grouped as $records) {
                $base = $records[0]; // Start with the first record
                $personIndex = 1;
                $callDuration = [];

                // Clear all person fields from base
                foreach (range(1, 11) as $i) {
                    foreach (['Name', 'L_C_A_T', 'C_S', 'C_D'] as $suffix) {
                        $base["L_P_{$i}_{$suffix}"] = '';
                    }
                }

                // Step 3: Merge persons uniquely
                foreach ($records as $record) {
                    for ($i = 1; $i <= 11; $i++) {
                        $callRaw = $record["L_P_{$i}_C_D"] ?? '';
                        $call = strtolower(trim($callRaw));
                        if ($call && !in_array($call, $callDuration)) {
                            // Use the level number (i) directly as the position
                            $base["L_P_{$i}_Name"] = $record["L_P_{$i}_Name"] ?? '';
                            $base["L_P_{$i}_L_C_A_T"] = $record["L_P_{$i}_L_C_A_T"] ?? '';
                            $base["L_P_{$i}_C_S"] = $record["L_P_{$i}_C_S"] ?? '';
                            $base["L_P_{$i}_C_D"] = $record["L_P_{$i}_C_D"] ?? '';
                            $callDuration[] = $call;
                        }
                    }
                }

                $final[] = $base;
            }

            $allData = $final;
            $csvFileName = 'answered_unanswered_calls' . date('Y-m-d_H-i-s') . '.csv';
            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            Log::debug("============================ answered un-answered calls export start : " . date('d-M-Y h:i:s A') . "============================");

            // Return the response with appropriate headers and file content
            return response()->stream(function () use ($allData) {
                $output = fopen('php://output', 'w');

                // Write headers to the CSV file
                fputcsv($output, [
                    'SN',
                    'HPSM_TT',
                    'SDTT_ID',
                    'Alarm Type',
                    'Node Name',
                    'DT Start',
                    'HPSM_TT Open',
                    'MTX UT Date',
                    'DT End',
                    'Person Name',
                    'L1 Name',
                    'L1 Call Attempt Time',
                    'L1 Call Status',
                    'L1 Call Duration',
                    'L2 Name',
                    'L2 Call Attempt Time',
                    'L2 Call Status',
                    'L2 Call Duration',
                    'L3 Name',
                    'L3 Call Attempt Time',
                    'L3 Call Status',
                    'L3 Call Duration',
                    'L4 Name',
                    'L4 Call Attempt Time',
                    'L4 Call Status',
                    'L4 Call Duration',
                    'L5 Name',
                    'L5 Call Attempt Time',
                    'L5 Call Status',
                    'L5 Call Duration',
                    'L6 Name',
                    'L6 Call Attempt Time',
                    'L6 Call Status',
                    'L6 Call Duration',
                    'L7 Name',
                    'L7 Call Attempt Time',
                    'L7 Call Status',
                    'L7 Call Duration',
                    'L8 Name',
                    'L8 Call Attempt Time',
                    'L8 Call Status',
                    'L8 Call Duration',
                    'L9 Name',
                    'L9 Call Attempt Time',
                    'L9 Call Status',
                    'L9 Call Duration',
                    'L10 Name',
                    'L10 Call Attempt Time',
                    'L10 Call Status',
                    'L10 Call Duration',
                    'L11 Name',
                    'L11 Call Attempt Time',
                    'L11 Call Status',
                    'L11 Call Duration',
                ]);

                foreach ($allData as  $index => $row) {
                    fputcsv($output, [
                        $index + 1,
                        $row['HPSM_TT'],
                        $row['SDTT_ID'],
                        $row['rca_name'],
                        $row['MTX_NODE_NAME'],
                        $row['MTX_ALARM_START_TIME'],
                        $row['MTX_HPSM_TT_CREATION_DATE'],
                        $row['MTX_UT_Date'],
                        $row['MTX_ALARM_END_TIME'],
                        $row['caller_name'],
                        $row['L_P_1_Name'],
                        $row['L_P_1_L_C_A_T'],
                        $row['L_P_1_C_S'],
                        $row['L_P_1_C_D'],
                        $row['L_P_2_Name'],
                        $row['L_P_2_L_C_A_T'],
                        $row['L_P_2_C_S'],
                        $row['L_P_2_C_D'],
                        $row['L_P_3_Name'],
                        $row['L_P_3_L_C_A_T'],
                        $row['L_P_3_C_S'],
                        $row['L_P_3_C_D'],
                        $row['L_P_4_Name'],
                        $row['L_P_4_L_C_A_T'],
                        $row['L_P_4_C_S'],
                        $row['L_P_4_C_D'],
                        $row['L_P_5_Name'],
                        $row['L_P_5_L_C_A_T'],
                        $row['L_P_5_C_S'],
                        $row['L_P_5_C_D'],
                        $row['L_P_6_Name'],
                        $row['L_P_6_L_C_A_T'],
                        $row['L_P_6_C_S'],
                        $row['L_P_6_C_D'],
                        $row['L_P_7_Name'],
                        $row['L_P_7_L_C_A_T'],
                        $row['L_P_7_C_S'],
                        $row['L_P_7_C_D'],
                        $row['L_P_8_Name'],
                        $row['L_P_8_L_C_A_T'],
                        $row['L_P_8_C_S'],
                        $row['L_P_8_C_D'],
                        $row['L_P_9_Name'],
                        $row['L_P_9_L_C_A_T'],
                        $row['L_P_9_C_S'],
                        $row['L_P_9_C_D'],
                        $row['L_P_10_Name'],
                        $row['L_P_10_L_C_A_T'],
                        $row['L_P_10_C_S'],
                        $row['L_P_10_C_D'],
                        $row['L_P_11_Name'],
                        $row['L_P_11_L_C_A_T'],
                        $row['L_P_11_C_S'],
                        $row['L_P_11_C_D'],
                    ]);
                }

                fclose($output);
            }, 200, $headers);

            Log::debug("============================ answered un-answered calls export end : " . date('d-M-Y h:i:s A') . "============================");
        } catch (Exception $ex) {
            return $this->commonController->response('failed', $ex->getMessage(), [], 500);
        }
    }

    //prakash
    // public function getMorethanTwentyFourHoursReport(Request $request)
    // {
    //     try {

    //         $rData = $this->sendXLSXFileForTwentyHoursOpenTickets();


    //         if(isset($rData) && !empty($rData)){

    //             sleep(20);

    //         }



    //         $twentyFourHoursAgo = Carbon::now()->subHours(24);

    //         $oldOpenTickets = MTX_Alarm::select('MTX_HPSM_TT', 'MTX_ALARM_START_DATE', 'MTX_HPSM_TT_CREATION_DATE', 'MTX_SPAN_CIR_NAME', 'rca_name')
    //             ->where('CURRENT_STATUS', 'OPEN')
    //             ->where('Domain', 'BSS')
    //             ->where('MTX_ALARM_START_DATE', '<', $twentyFourHoursAgo)
    //             ->orderBy('MTX_ALARM_START_DATE', 'DESC')
    //             ->get()
    //             ->toArray();

    //         $mail_content = view('emails.custom_mail', [
    //             'open_hpsm_tickets' => $oldOpenTickets,
    //             'email_message' => 'Summary of BSS Infra Alarms for Mass Closer',
    //         ])->render();



    //         $subject = "MCLOSURE";
    //         // $to = "nicerpahpe01@vodafoneidea.com";
    //         // $cc = "pratyush.srivastava@vodafoneidea.com";

    //         $to = "prakash.kumar@cloudcatch.co";
    //         $cc = "prakash.kumar@cloudcatch.co";

    //        // $response = CustomHelpers::sendMailWithFile($to, $cc, $subject, $mail_content,'SM_TT_CLOSURE.xls');

    //         // $response = CustomHelpers::sendMailWithFile($to, $cc, $subject,null,'SM_TT_CLOSURE.csv');


    //     } catch (\Throwable $th) {
    //         Log::debug("Email message error - " . $th->getMessage());
    //         dd("Catch Error ==>  " . $th->getMessage());
    //     }
    // }

    //ankit
    public function getMorethanTwentyFourHoursReport(Request $request)
    {
        try {

            $rData = $this->sendXLSXFileForTwentyHoursOpenTickets();


            if (isset($rData) && !empty($rData)) {

                sleep(20);
            }
            return $rData;


            $twentyFourHoursAgo = Carbon::now()->subHours(24);

            $oldOpenTickets = MTX_Alarm::select('MTX_HPSM_TT', 'MTX_ALARM_START_DATE', 'MTX_HPSM_TT_CREATION_DATE', 'MTX_SPAN_CIR_NAME', 'rca_name')
                ->where('CURRENT_STATUS', 'OPEN')
                ->where('Domain', 'BSS')
                ->where('MTX_ALARM_START_DATE', '<', $twentyFourHoursAgo)
                ->orderBy('MTX_ALARM_START_DATE', 'DESC')
                ->get()
                ->toArray();

            $mail_content = view('emails.custom_mail', [
                'open_hpsm_tickets' => $oldOpenTickets,
                'email_message' => 'Summary of BSS Infra Alarms for Mass Closer',
            ])->render();



            $subject = "MCLOSURE";
            // $to = "nicerpahpe01@vodafoneidea.com";
            // $cc = "pratyush.srivastava@vodafoneidea.com";

            $to = "prakash.kumar@cloudcatch.co";
            $cc = "prakash.kumar@cloudcatch.co";

            // $response = CustomHelpers::sendMailWithFile($to, $cc, $subject, $mail_content,'SM_TT_CLOSURE.xls');

            // $response = CustomHelpers::sendMailWithFile($to, $cc, $subject,null,'SM_TT_CLOSURE.csv');


        } catch (\Throwable $th) {
            Log::debug("Email message error - " . $th->getMessage());
            dd("Catch Error ==>  " . $th->getMessage());
        }
    }

    //prakash
    // public function sendXLSXFileForTwentyHoursOpenTickets(){

    //     $twentyFourHoursAgo = Carbon::now()->subHours(24);

    //     $openData = MTX_Alarm::select('MTX_HPSM_TT')
    //         ->where('CURRENT_STATUS', 'OPEN')
    //         ->where('Domain', 'BSS')
    //         ->where('MTX_ALARM_START_DATE', '<', $twentyFourHoursAgo)
    //         ->orderBy('MTX_ALARM_START_DATE', 'desc')
    //         ->get();

    //     // Define headers for Excel columns
    //     $headers = ['INCIDENT_ID', 'ACTION_TYPE', 'CLOSURE_CODE', 'SOLUTION', 'CLOSURE_COMMENTS', 'RFO'];


    //      // Set the path to store the CSV
    //     $csvDirectory = public_path('csvAttech');

    //     // Check if the directory exists, create it if not
    //     if (!is_dir($csvDirectory)) {
    //         mkdir($csvDirectory, 0777, true); // Create the directory if it doesn't exist
    //     }

    //     // Set the filename with the current date and time
    //     $csvFileName = 'SM_TT_CLOSURE.csv';
    //     $csvFilePath = $csvDirectory . DIRECTORY_SEPARATOR . $csvFileName;

    //     // Open the file for writing
    //     $csv = fopen($csvFilePath, 'w');


    //     fputcsv($csv, [

    //         'INCIDENT_ID',
    //         'ACTION_TYPE',
    //         'CLOSURE_CODE',
    //         'SOLUTION',
    //         'CLOSURE_COMMENTS',
    //         'RFO',
    //     ]);

    //     foreach ($openData as $record) {
    //         $csvRecord = [];
    //         $csvRecord[] = $record->MTX_HPSM_TT;
    //         $csvRecord[] = 'False TT';
    //         $csvRecord[] = 'False TT';
    //         $csvRecord[] = 'False TT';
    //         $csvRecord[] = 'False TT';
    //         $csvRecord[] = 'False TT';

    //         fputcsv($csv, (array) $csvRecord);
    //     }

    //     // Close the file pointer
    //     fclose($csv);

    //     Log::debug(' ====================================================> CSV export completed and saved.');

    //     // Provide the file path to the user (You can also return the file path if needed)
    //     return response()->json([
    //         'success' => true,
    //         'message' => 'CSV file has been saved successfully.',
    //         'file_path' => '/csvAttech/' . $csvFileName, // Relative path
    //     ]);
    // }

    public function sendXLSXFileForTwentyHoursOpenTickets()
    {
        $twentyFourHoursAgo = Carbon::now()->subHours(24);

        $openData = MTX_Alarm::select('MTX_HPSM_TT')
            ->where('CURRENT_STATUS', 'OPEN')
            ->where('Domain', 'BSS')
            ->where('MTX_ALARM_START_DATE', '<', $twentyFourHoursAgo)
            ->orderBy('MTX_ALARM_START_DATE', 'desc')
            ->get();

        $csvFileName = 'SM_TT_CLOSURE.csv';

        $headers = [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename=$csvFileName",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        return response()->stream(function () use ($openData) {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'INCIDENT_ID',
                'ACTION_TYPE',
                'CLOSURE_CODE',
                'SOLUTION',
                'CLOSURE_COMMENTS',
                'RFO',
            ]);
            foreach ($openData as $record) {
                fputcsv($output, [
                    $record->MTX_HPSM_TT,
                    'False TT',
                    'False TT',
                    'False TT',
                    'False TT',
                    'False TT'
                ]);
            }
            fclose($output);
        }, 200, $headers);
    }


    /*public function sendXLSXFileForTwentyHoursOpenTickets(){

        $twentyFourHoursAgo = Carbon::now()->subHours(24);

        // Fetch data
        $openData = MTX_Alarm::select('MTX_HPSM_TT')
            ->where('CURRENT_STATUS', 'OPEN')
            ->where('Domain', 'BSS')
            ->where('MTX_ALARM_START_DATE', '<', $twentyFourHoursAgo)
            ->orderBy('MTX_ALARM_START_DATE', 'desc')
            ->get();

        // Define headers for Excel columns
        $headers = ['INCIDENT_ID', 'ACTION_TYPE', 'CLOSURE_CODE', 'SOLUTION', 'CLOSURE_COMMENTS', 'RFO'];

        // Start XML content for Excel (SpreadsheetML)
        $xmlContent = <<<XML
    <?xml version="1.0"?>
    <?mso-application progid="Excel.Sheet"?>
    <Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
            xmlns:o="urn:schemas-microsoft-com:office:office"
            xmlns:x="urn:schemas-microsoft-com:office:excel"
            xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"
            xmlns:html="http://www.w3.org/TR/REC-html40">
    <Styles>
        <Style ss:ID="Default" ss:Name="Normal">
        <Alignment ss:Vertical="Bottom"/>
        <Borders/>
        <Font/>
        <Interior/>
        <NumberFormat/>
        <Protection/>
        </Style>
    </Styles>
    <Worksheet ss:Name="Total TTs">
        <Table>
        <Row>
    XML;

        // Add header row
        foreach ($headers as $header) {
            $xmlContent .= "<Cell><Data ss:Type=\"String\">" . htmlspecialchars($header) . "</Data></Cell>\n";
        }

        $xmlContent .= "</Row>\n";

        // Add data rows
        foreach ($openData as $row) {
            $xmlContent .= "<Row>\n";

            // Add INCIDENT_ID (from DB)
            $incidentId = $row->MTX_HPSM_TT ?? '';
            $xmlContent .= "<Cell><Data ss:Type=\"String\">" . htmlspecialchars($incidentId) . "</Data></Cell>\n";

            // Add remaining columns with default value
            for ($i = 1; $i < count($headers); $i++) {
                $xmlContent .= "<Cell><Data ss:Type=\"String\">False TT</Data></Cell>\n";
            }

            $xmlContent .= "</Row>\n";
        }

        // Close Table and add empty Manual TTs sheet
        $xmlContent .= <<<XML
        </Table>
    </Worksheet>
    <Worksheet ss:Name="Manual TTs">
        <Table>
      
        </Table>
    </Worksheet>
    </Workbook>
    XML;

        // Set output directory and file path
        $xlsDirectory = public_path('csvAttech');

        if (!File::exists($xlsDirectory)) {
            File::makeDirectory($xlsDirectory, 0777, true);
        }

        $xlsFileName = 'SM_TT_CLOSURE.xls';
        $xlsFilePath = $xlsDirectory . DIRECTORY_SEPARATOR . $xlsFileName;

        // Write file
        file_put_contents($xlsFilePath, $xmlContent);
        chmod($xlsFilePath, 0775); // Optional: set file permissions

        // Optional logging
        Log::info("XLS file generated: $xlsFilePath");

        // Optionally return path or file download
        //return response()->download($xlsFilePath);


        return response()->json([
            'message' => 'CSV file has been saved successfully.',
            'file_path' => '/csvAttech/' . $xlsFilePath, 
        ]);


    }*/



    /*public function sendXLSXFileForTwentyHoursOpenTickets(){

        $twentyFourHoursAgo = Carbon::now()->subHours(24);

        $openData = MTX_Alarm::select('MTX_HPSM_TT')
            ->where('CURRENT_STATUS', 'OPEN')
            ->where('Domain', 'BSS')
            ->where('MTX_ALARM_START_DATE', '<', $twentyFourHoursAgo)
            ->orderBy('MTX_ALARM_START_DATE', 'desc')
            ->get();

        $xmlContent = <<<XML
    <?xml version="1.0"?>
    <?mso-application progid="Excel.Sheet"?>
    <Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
            xmlns:o="urn:schemas-microsoft-com:office:office"
            xmlns:x="urn:schemas-microsoft-com:office:excel"
            xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"
            xmlns:html="http://www.w3.org/TR/REC-html40">
        <Styles>
            <Style ss:ID="Default" ss:Name="Normal">
                <Alignment ss:Vertical="Bottom"/>
                <Borders/>
                <Font/>
                <Interior/>
                <NumberFormat/>
                <Protection/>
            </Style>
        </Styles>
        <Worksheet ss:Name="Total TTs">
            <Table>
    XML;

        // Define the headers you want
        $headers = ['INCIDENT_ID', 'ACTION_TYPE', 'CLOSURE_CODE', 'SOLUTION', 'CLOSURE_COMMENTS', 'RFO'];

        // Add header row
        $xmlContent .= "<Row>\n";
        foreach ($headers as $header) {
            $xmlContent .= "<Cell><Data ss:Type=\"String\">" . htmlspecialchars($header) . "</Data></Cell>\n";
        }
        $xmlContent .= "</Row>\n";

        // Add data rows
        foreach ($openData as $row) {
            $xmlContent .= "<Row>\n";

            // INCIDENT_ID from DB
            $incidentId = $row->MTX_HPSM_TT ?? '';
            $xmlContent .= "<Cell><Data ss:Type=\"String\">" . htmlspecialchars($incidentId) . "</Data></Cell>\n";

            // All others set to 'False TT'
            for ($i = 1; $i < count($headers); $i++) {
                $xmlContent .= "<Cell><Data ss:Type=\"String\">False TT</Data></Cell>\n";
            }

            $xmlContent .= "</Row>\n";
        }

        $xmlContent .= <<<XML
            </Table>
        </Worksheet>
        <Worksheet ss:Name="Manual TTs">
            <Table>
                <!-- Optional manual data -->
            </Table>
        </Worksheet>
    </Workbook>
    XML;

        // Output directory
        $xlsDirectory = public_path('csvAttech');

        if (!File::exists($xlsDirectory)) {
            File::makeDirectory($xlsDirectory, 0777, true);
        }

        $xlsFileName = 'SM_TT_CLOSURE.xls';
        $xlsFilePath = $xlsDirectory . DIRECTORY_SEPARATOR . $xlsFileName;
      
        file_put_contents($xlsFilePath, $xmlContent);

    }*/



    private function fetchApiResponse($hpsmTT)
    {



        return Http::withHeaders([
            'Accept' => 'application/json',
            'Content-Type' => 'application/json; charset=utf-8',
            'Authorization' => 'Basic SE9UT0FVVE9NQVRJT046UXdlciEyMzQ='
        ])->get('http://10.19.32.34:13095/SM/9/rest/VIINMChatBot/' . $hpsmTT);
    }


    public function dailyAutoMail()
    {
        try {
            $yesterday = \Carbon\Carbon::yesterday()->toDateString();
            $lastMonthStart = \Carbon\Carbon::now()->subMonthNoOverflow()->startOfMonth()->toDateString();
            $lastMonthEnd = \Carbon\Carbon::now()->subMonthNoOverflow()->endOfMonth()->toDateString();

            $alarmNameMap = [
                'RCA :RectifierFail'       => 'RCA: RECTIFIER_FAIL',
                'RCA :AcFail'              => 'RCA: AC_FAIL',
                'RCA :HighRoomTemperature' => 'RCA: HIGH_ROOM_TEMPERATURE',
                'RCA :LowBattery'          => 'RCA: LOW_BATTERY',
                'RCA :DgFailToStart'       => 'RCA: DG_FAIL_TO_START',
                'RCA :FireSmoke'           => 'RCA: FIRE_AND_SMOKE',
            ];
            $thresholdMinutesByAlarm = [
                'RCA: AC_FAIL' => 12,
                'RCA: RECTIFIER_FAIL' => 12,
                'RCA: LOW_BATTERY' => 2,
                'RCA: HIGH_ROOM_TEMPERATURE' => 2,
                'RCA: DG_FAIL_TO_START' => 12,
                'RCA: FIRE_AND_SMOKE' => 2,

            ];

            $fetchRecords = function ($startDate, $endDate) use ($thresholdMinutesByAlarm) {
                return MTX_Alarm::select(
                    'id',
                    'mtx_tbl_nds_alarm.MTX_HPSM_TT',
                    'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                    'mtx_tbl_nds_alarm.MTX_DOMAIN',
                    'mtx_tbl_nds_alarm.MTX_NSSID',
                    'mtx_tbl_nds_alarm.MTX_SITE_NAME',
                    'mtx_tbl_nds_alarm.rca_name',
                    'mtx_tbl_nds_alarm.RCA',
                    'mtx_tbl_nds_alarm.MTX_HPSM_TT_CREATION_TIME',
                    'tbl_esclation_matrix.SITE_TYPE',
                    'mtx_tbl_nds_alarm.MTX_ALARM_START_DATE',
                    'mtx_tbl_nds_alarm.MTX_ALARM_START_TIME',
                    'mtx_tbl_nds_alarm.json_rcvd_time',
                    'mtx_tbl_nds_alarm.MTX_HPSM_TT_CREATION_DATE',
                    'mtx_tbl_nds_alarm.MTX_ALARM_END_DATE',
                    'mtx_tbl_nds_alarm.ClosedTime',
                    'mtx_tbl_nds_alarm.CREATED_AT',
                    'tbl_esclation_matrix.Site_Name',
                    'mtx_tbl_nds_alarm.IP_VENDOR',
                    DB::raw("CONCAT(
                        LPAD(FLOOR(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_HPSM_TT_CREATION_DATE) / 3600), 2, '0'), ':',
                        LPAD(FLOOR(MOD(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_HPSM_TT_CREATION_DATE) / 60, 60)), 2, '0'), ':',
                        LPAD(MOD(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_HPSM_TT_CREATION_DATE), 60), 2, '0')
                    ) as hpstt_mttr"),
                    DB::raw("CONCAT(
                        LPAD(FLOOR(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_ALARM_END_DATE) / 3600), 2, '0'), ':',
                        LPAD(FLOOR(MOD(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_ALARM_END_DATE) / 60, 60)), 2, '0'), ':',
                        LPAD(MOD(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_ALARM_END_DATE), 60), 2, '0')
                    ) as dt_mttr"),
                    DB::raw("CONCAT(
                        LPAD(FLOOR(TIMESTAMPDIFF(SECOND, CREATED_AT, ClosedTime) / 3600), 2, '0'), ':',
                        LPAD(FLOOR(MOD(TIMESTAMPDIFF(SECOND, CREATED_AT, ClosedTime) / 60, 60)), 2, '0'), ':',
                        LPAD(MOD(TIMESTAMPDIFF(SECOND, CREATED_AT, ClosedTime), 60), 2, '0')
                    ) as sd_mttr")
                )
                    ->join('tbl_esclation_matrix', 'mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
                    ->whereBetween('CREATED_AT', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
                    ->where('IS_BUNCH_TT', 'NO')
                    //->whereIn('rca_name', array_keys($thresholdMinutesByAlarm))
                    ->whereIn('rca_name', [
                        'RCA: AC_FAIL',
                        'RCA: RECTIFIER_FAIL',
                        'RCA: LOW_BATTERY',
                        'RCA: HIGH_ROOM_TEMPERATURE',
                        'RCA: DG_FAIL_TO_START',
                        'RCA: FIRE_AND_SMOKE',

                        // Alternate names
                        'RCA :RectifierFail',
                        'RCA :AcFail',
                        'RCA :HighRoomTemperature',
                        'RCA :LowBattery',
                        'RCA :DgFailToStart',
                        'RCA :FireSmoke',
                    ])
                    ->where(function ($q) {
                        $q->whereNotIn('rca_name', [
                            'RCA: AC_FAIL',
                            'RCA: RECTIFIER_FAIL',
                            'RCA: DG_FAIL_TO_START',

                            // Alternate names
                            'RCA :AcFail',
                            'RCA :RectifierFail',
                            'RCA :DgFailToStart'
                        ])
                            ->orWhere(function ($q2) {
                                $q2->whereIn('rca_name', [
                                    'RCA: AC_FAIL',
                                    'RCA: RECTIFIER_FAIL',
                                    'RCA: DG_FAIL_TO_START',

                                    // Alternate names
                                    'RCA :AcFail',
                                    'RCA :RectifierFail',
                                    'RCA :DgFailToStart'
                                ])
                                    ->where('tbl_esclation_matrix.SITE_TYPE', '!=', 'HUB');
                            });
                    })
                    ->get();
            };

            $prepareReportData = function ($records) use ($thresholdMinutesByAlarm) {
                $alarmNameMap = [
                    'RCA :RectifierFail'       => 'RCA: RECTIFIER_FAIL',
                    'RCA :AcFail'              => 'RCA: AC_FAIL',
                    'RCA :HighRoomTemperature' => 'RCA: HIGH_ROOM_TEMPERATURE',
                    'RCA :LowBattery'          => 'RCA: LOW_BATTERY',
                    'RCA :DgFailToStart'       => 'RCA: DG_FAIL_TO_START',
                    'RCA :FireSmoke'           => 'RCA: FIRE_AND_SMOKE',
                ];
                $breachRows = [];
                $delayBucketsByAlarm = [];
                $totalCountByAlarm = [
                    'RCA: AC_FAIL' => 0,
                    'RCA: RECTIFIER_FAIL' => 0,
                    'RCA: LOW_BATTERY' => 0,
                    'RCA: HIGH_ROOM_TEMPERATURE' => 0,
                    'RCA: DG_FAIL_TO_START' => 0,
                    'RCA: FIRE_AND_SMOKE' => 0,
                ];
                $breachCountByAlarm = $totalCountByAlarm;

                foreach ($thresholdMinutesByAlarm as $alarm => $val) {
                    $delayBucketsByAlarm[$alarm] = [
                        '2-12' => 0,
                        '12-30' => 0,
                        '30-60' => 0,
                        '60-180' => 0,
                        '>180' => 0,
                        'total' => 0
                    ];
                }

                foreach ($records as $r) {
                    if (isset($alarmNameMap[$r->rca_name])) {
                        $r->rca_name = $alarmNameMap[$r->rca_name];
                    }

                    if (isset($totalCountByAlarm[$r->rca_name])) {
                        $totalCountByAlarm[$r->rca_name]++;
                    }

                    $threshold = $thresholdMinutesByAlarm[$r->rca_name] ?? null;
                    $delayMinutes = null;
                    $breach = 'NO';
                    $calcResult = null;
                    $alarmStartForCalc = null;
                    $ttCreationForCalc = null;

                    if (!empty($r->MTX_ALARM_START_DATE)) {
                        try {
                            $alarmStartForCalc = \Carbon\Carbon::parse($r->MTX_ALARM_START_DATE, 'UTC');
                        } catch (\Exception $e) {
                            $alarmStartForCalc = null;
                        }
                    }

                    if (!empty($r->MTX_HPSM_TT_CREATION_DATE)) {
                        try {
                            $ttCreationForCalc = \Carbon\Carbon::parse($r->MTX_HPSM_TT_CREATION_DATE, 'UTC');
                        } catch (\Exception $e) {
                            $ttCreationForCalc = null;
                        }
                    }

                    if ($alarmStartForCalc && $ttCreationForCalc && $threshold !== null) {
                        $delayMinutes = $alarmStartForCalc->diffInMinutes($ttCreationForCalc, false);
                        $calcResult = $threshold . " min";
                        $breach = $delayMinutes > $threshold ? 'YES' : 'NO';
                    }

                    if ($delayMinutes !== null && isset($delayBucketsByAlarm[$r->rca_name])) {
                        $delayBucketsByAlarm[$r->rca_name]['total']++;
                        if ($delayMinutes > 2 && $delayMinutes <= 12) {
                            $delayBucketsByAlarm[$r->rca_name]['2-12']++;
                        } elseif ($delayMinutes > 12 && $delayMinutes <= 30) {
                            $delayBucketsByAlarm[$r->rca_name]['12-30']++;
                        } elseif ($delayMinutes > 30 && $delayMinutes <= 60) {
                            $delayBucketsByAlarm[$r->rca_name]['30-60']++;
                        } elseif ($delayMinutes > 60 && $delayMinutes <= 180) {
                            $delayBucketsByAlarm[$r->rca_name]['60-180']++;
                        } elseif ($delayMinutes > 180) {
                            $delayBucketsByAlarm[$r->rca_name]['>180']++;
                        }
                    }

                    if ($breach === 'YES' && $alarmStartForCalc && $ttCreationForCalc && $delayMinutes >= $threshold) {
                        if (isset($breachCountByAlarm[$r->rca_name])) {
                            $breachCountByAlarm[$r->rca_name]++;
                        }

                        $breachRows[] = [
                            'id' => $r->id,
                            'tt' => $r->MTX_HPSM_TT,
                            'domain' => $r->MTX_DOMAIN,
                            'circle' => $r->MTX_SPAN_CIR_NAME,
                            'alarm' => $r->rca_name,
                            'nssid' => $r->MTX_NSSID,
                            'site' => $r->MTX_SITE_NAME,
                            'MTX_ALARM_START_DATE' => $r->MTX_ALARM_START_DATE,
                            'MTX_HPSM_TT_CREATION_DATE' => $r->MTX_HPSM_TT_CREATION_DATE,
                            'ClosedTime' => $r->ClosedTime,
                            'SITE_TYPE' => $r->SITE_TYPE,
                            'Site_Name' => $r->Site_Name,
                            'IP_VENDOR' => $r->IP_VENDOR,
                            'calc' => $calcResult,
                            'hpstt_mttr' => $r->hpstt_mttr,
                            'RCA' => $r->RCA,
                            'CREATED_AT' => $r->CREATED_AT,
                            'MTX_ALARM_END_DATE' => $r->MTX_ALARM_END_DATE,
                            'dt_mttr' => $r->dt_mttr,
                            'sd_mttr' => $r->sd_mttr,
                        ];
                    }
                }

                $skipBucketRCA = [
                    'RCA: AC_FAIL',
                    'RCA: RECTIFIER_FAIL',
                    'RCA: DG_FAIL_TO_START'
                ];

                foreach ($skipBucketRCA as $rca) {
                    if (isset($delayBucketsByAlarm[$rca])) {
                        $delayBucketsByAlarm[$rca]['2-12'] = 0;
                    }
                }

                $percentageBuckets = [];
                foreach ($delayBucketsByAlarm as $alarm => $buckets) {
                    $total = $buckets['total'];
                    if (in_array($alarm, $skipBucketRCA, true)) {
                        $total = $total - $buckets['2-12'];
                    }
                    if ($total <= 0) {
                        $percentageBuckets[$alarm] = [
                            '2-12'   => 0,
                            '12-30'  => 0,
                            '30-60'  => 0,
                            '60-180' => 0,
                            '>180'   => 0,
                        ];
                        continue;
                    }
                    $percentageBuckets[$alarm] = [
                        '2-12'   => in_array($alarm, $skipBucketRCA, true) ? 0 : round(($buckets['2-12'] / $total) * 100, 2),
                        '12-30'  => round(($buckets['12-30'] / $total) * 100, 2),
                        '30-60'  => round(($buckets['30-60'] / $total) * 100, 2),
                        '60-180' => round(($buckets['60-180'] / $total) * 100, 2),
                        '>180'   => round(($buckets['>180'] / $total) * 100, 2),
                    ];
                }

                return [
                    'breachRows' => $breachRows,
                    'delayBucketsByAlarm' => $delayBucketsByAlarm,
                    'percentageBuckets' => $percentageBuckets,
                    'totalCountByAlarm' => $totalCountByAlarm,
                    'breachCountByAlarm' => $breachCountByAlarm,
                ];
            };

            $dailyData = $prepareReportData($fetchRecords($yesterday, $yesterday));
            $lastMonthData = $prepareReportData($fetchRecords($lastMonthStart, $lastMonthEnd));

            $reportLabels = [
                'RCA: AC_FAIL' => 'AC FAIL',
                'RCA: RECTIFIER_FAIL' => 'RECTIFIER FAIL',
                'RCA: LOW_BATTERY' => 'LOW BATTERY',
                'RCA: HIGH_ROOM_TEMPERATURE' => 'HIGH ROOM TEMP',
                'RCA: DG_FAIL_TO_START' => 'DG FAIL TO START',
                'RCA: FIRE_AND_SMOKE' => 'FIRE AND SMOKE',
            ];

            $cntAcFail = $dailyData['breachCountByAlarm']['RCA: AC_FAIL'] ?? 0;
            $cntRectifier = $dailyData['breachCountByAlarm']['RCA: RECTIFIER_FAIL'] ?? 0;
            $cntLowBattery = $dailyData['breachCountByAlarm']['RCA: LOW_BATTERY'] ?? 0;
            $cntHighTemp = $dailyData['breachCountByAlarm']['RCA: HIGH_ROOM_TEMPERATURE'] ?? 0;
            $cntDgFail = $dailyData['breachCountByAlarm']['RCA: DG_FAIL_TO_START'] ?? 0;
            $cntFireSmoke = $dailyData['breachCountByAlarm']['RCA: FIRE_AND_SMOKE'] ?? 0;

            // Build HTML email content (only Threshold Summary table)
            $mail_content = '
        <html>
        <head>
            <style>
                body { font-family: Arial, Helvetica, sans-serif; background-color: #f0f0f0; }
                .container {margin: 0 auto; padding: 20px; background-color: #fff; border-radius: 5px; }
                table { width: 100%; border-collapse: collapse; border: 1px solid #ccc; margin-bottom: 10px; font-size:11px; }
                th, td { border: 1px solid #ccc; padding: 8px; text-align: center; }
                .firstHeader{ background-color:#17A2B8; color:#fff; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="firstHeader" style="padding: 10px; font-weight: bold; text-align:center; margin-bottom:8px;">
					HPSM TTs Created Beyond Threshold Limits - ' . $yesterday . '
                </div>
                <table style="width:100%; border-collapse:collapse; font-size:12px;">

    <tr style="background:#17A2B8; color:#fff;">
        <th colspan="7" style="padding:10px;">Threshold Summary</th>
    </tr>

    <tr style="background:#f2f2f2;">
        <th></th>
        <th>AC FAIL</th>
        <th>RECTIFIER FAIL</th>
        <th>LOW BATTERY</th>
        <th>HIGH ROOM TEMP</th>
        <th>DG FAIL TO START</th>
        <th>FIRE AND SMOKE</th>
    </tr>

    <tr>
        <td><b>Threshold</b></td>
        <td>12 mins</td>
        <td>12 mins</td>
        <td>2 mins</td>
        <td>2 mins</td>
        <td>12 mins</td>
        <td>2 mins</td>
    </tr>

    <tr>
        <td><b>Breach Count</b></td>
        
        <td>' . $cntAcFail . '</td>
        <td>' . $cntRectifier . '</td>
        <td>' . $cntLowBattery . '</td>
        <td>' . $cntHighTemp . '</td>
        <td>' . $cntDgFail . '</td>
        <td>' . $cntFireSmoke . '</td>
    </tr>

    <tr>
    <td><b>Total Alarm Count</b></td>
    <td>' . ($dailyData['totalCountByAlarm']['RCA: AC_FAIL'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['RCA: RECTIFIER_FAIL'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['RCA: LOW_BATTERY'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['RCA: HIGH_ROOM_TEMPERATURE'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['RCA: DG_FAIL_TO_START'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['RCA: FIRE_AND_SMOKE'] ?? 0) . '</td>
</tr>

</table>

<br>

<table style="width:100%; border-collapse:collapse; font-size:12px;">

    <tr style="background:#17A2B8; color:#fff;">
        <th colspan="7" style="padding:10px;">Delay Distribution</th>
    </tr>

    <tr style="background:#f2f2f2;">
        <th>Time Bucket</th>
        <th>AC FAIL</th>
        <th>RECTIFIER FAIL</th>
        <th>LOW BATTERY</th>
        <th>HIGH ROOM TEMP</th>
        <th>DG FAIL TO START</th>
        <th>FIRE AND SMOKE</th>
    </tr>

    <tr>
        <td><b>% Contribution</b></td>
        <td>' . ($dailyData['percentageBuckets']['RCA: AC_FAIL']['2-12'] ?? 0) . '%</td>
        <td>' . ($dailyData['percentageBuckets']['RCA: RECTIFIER_FAIL']['2-12'] ?? 0) . '%</td>
        <td>' . ($dailyData['percentageBuckets']['RCA: LOW_BATTERY']['2-12'] ?? 0) . '%</td>
        <td>' . ($dailyData['percentageBuckets']['RCA: HIGH_ROOM_TEMPERATURE']['2-12'] ?? 0) . '%</td>
        <td>' . ($dailyData['percentageBuckets']['RCA: DG_FAIL_TO_START']['2-12'] ?? 0) . '%</td>
        <td>' . ($dailyData['percentageBuckets']['RCA: FIRE_AND_SMOKE']['2-12'] ?? 0) . '%</td>
    </tr>

    <tr>
        <td>2–12 mins</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: AC_FAIL']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: RECTIFIER_FAIL']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: LOW_BATTERY']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: HIGH_ROOM_TEMPERATURE']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: DG_FAIL_TO_START']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: FIRE_AND_SMOKE']['2-12'] ?? 0) . '</td>
    </tr>

    <tr>
        <td>12–30 mins</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: AC_FAIL']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: RECTIFIER_FAIL']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: LOW_BATTERY']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: HIGH_ROOM_TEMPERATURE']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: DG_FAIL_TO_START']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: FIRE_AND_SMOKE']['12-30'] ?? 0) . '</td>
    </tr>

    <tr>
        <td>30–60 mins</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: AC_FAIL']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: RECTIFIER_FAIL']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: LOW_BATTERY']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: HIGH_ROOM_TEMPERATURE']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: DG_FAIL_TO_START']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: FIRE_AND_SMOKE']['30-60'] ?? 0) . '</td>
    </tr>

    <tr>
        <td>60–180 mins</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: AC_FAIL']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: RECTIFIER_FAIL']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: LOW_BATTERY']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: HIGH_ROOM_TEMPERATURE']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: DG_FAIL_TO_START']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: FIRE_AND_SMOKE']['60-180'] ?? 0) . '</td>
    </tr>

    <tr>
        <td>>180 mins</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: AC_FAIL']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: RECTIFIER_FAIL']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: LOW_BATTERY']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: HIGH_ROOM_TEMPERATURE']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: DG_FAIL_TO_START']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['RCA: FIRE_AND_SMOKE']['>180'] ?? 0) . '</td>
    </tr>

</table>

                <p>
                    <br><br>Regards,<br>
                    CloudCatch MTX SmartDesk Team
                    <br>Note: This is a system-generated mail. Please do not reply.
                </p>
            </div>
        </body>
        </html>';

            $buildSummaryRowsXml = function ($periodLabel, $data) use ($reportLabels, $thresholdMinutesByAlarm) {
                $xml = '';
                foreach ($reportLabels as $alarmKey => $label) {
                    $xml .= '<Row>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($periodLabel, ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($label, ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($thresholdMinutesByAlarm[$alarmKey] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['breachCountByAlarm'][$alarmKey] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['totalCountByAlarm'][$alarmKey] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['delayBucketsByAlarm'][$alarmKey]['2-12'] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['delayBucketsByAlarm'][$alarmKey]['12-30'] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['delayBucketsByAlarm'][$alarmKey]['30-60'] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['delayBucketsByAlarm'][$alarmKey]['60-180'] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['delayBucketsByAlarm'][$alarmKey]['>180'] ?? 0) . '</Data></Cell>';
                    $xml .= '</Row>';
                }
                return $xml;
            };

            $buildDetailRowsXml = function ($periodLabel, $rows) {
                $xml = '';
                foreach ($rows as $row) {
                    $xml .= '<Row>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($periodLabel, ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . (int)($row['id'] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['tt'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['domain'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['circle'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['alarm'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['nssid'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['site'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['MTX_ALARM_START_DATE'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['MTX_HPSM_TT_CREATION_DATE'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['ClosedTime'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['SITE_TYPE'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['Site_Name'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['IP_VENDOR'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['calc'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['hpstt_mttr'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['RCA'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['CREATED_AT'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['MTX_ALARM_END_DATE'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['dt_mttr'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['sd_mttr'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '</Row>';
                }
                return $xml;
            };

            $xlsContent = '<?xml version="1.0"?>';
            $xlsContent .= '<?mso-application progid="Excel.Sheet"?>';
            $xlsContent .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" ';
            $xlsContent .= 'xmlns:o="urn:schemas-microsoft-com:office:office" ';
            $xlsContent .= 'xmlns:x="urn:schemas-microsoft-com:office:excel" ';
            $xlsContent .= 'xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet" ';
            $xlsContent .= 'xmlns:html="http://www.w3.org/TR/REC-html40">';
            $xlsContent .= '<Worksheet ss:Name="Summary"><Table>';
            $xlsContent .= '<Row><Cell><Data ss:Type="String">Period</Data></Cell><Cell><Data ss:Type="String">Alarm</Data></Cell><Cell><Data ss:Type="String">Threshold (Min)</Data></Cell><Cell><Data ss:Type="String">Breach Count</Data></Cell><Cell><Data ss:Type="String">Total Alarm Count</Data></Cell><Cell><Data ss:Type="String">2-12</Data></Cell><Cell><Data ss:Type="String">12-30</Data></Cell><Cell><Data ss:Type="String">30-60</Data></Cell><Cell><Data ss:Type="String">60-180</Data></Cell><Cell><Data ss:Type="String">&gt;180</Data></Cell></Row>';
            $xlsContent .= $buildSummaryRowsXml('Yesterday (' . $yesterday . ')', $dailyData);
            $xlsContent .= $buildSummaryRowsXml('Last Month (' . $lastMonthStart . ' to ' . $lastMonthEnd . ')', $lastMonthData);
            $xlsContent .= '</Table></Worksheet>';

            $xlsContent .= '<Worksheet ss:Name="Sheet"><Table>';
            $xlsContent .= '<Row><Cell><Data ss:Type="String">Period</Data></Cell><Cell><Data ss:Type="String">ID</Data></Cell><Cell><Data ss:Type="String">MTX_HPSM_TT</Data></Cell><Cell><Data ss:Type="String">MTX_DOMAIN</Data></Cell><Cell><Data ss:Type="String">MTX_SPAN_CIR_NAME</Data></Cell><Cell><Data ss:Type="String">rca_name</Data></Cell><Cell><Data ss:Type="String">MTX_NSSID</Data></Cell><Cell><Data ss:Type="String">MTX_SITE_NAME</Data></Cell><Cell><Data ss:Type="String">DT Start time</Data></Cell><Cell><Data ss:Type="String">HPSM TT Start Time</Data></Cell><Cell><Data ss:Type="String">SD Closure time</Data></Cell><Cell><Data ss:Type="String">site_type</Data></Cell><Cell><Data ss:Type="String">Site_Name</Data></Cell><Cell><Data ss:Type="String">IP Vendor</Data></Cell><Cell><Data ss:Type="String">Threshold Time</Data></Cell><Cell><Data ss:Type="String">Display(HPSM creation time - Down Time)</Data></Cell><Cell><Data ss:Type="String">RCA SMS</Data></Cell><Cell><Data ss:Type="String">SD Creation Time</Data></Cell><Cell><Data ss:Type="String">DT End Time</Data></Cell><Cell><Data ss:Type="String">Display ( DT End time - DT Start Time)</Data></Cell><Cell><Data ss:Type="String">Display ( SD Creation Time - SD Closure Time)</Data></Cell></Row>';
            $xlsContent .= $buildDetailRowsXml('Yesterday (' . $yesterday . ')', $dailyData['breachRows']);
            $xlsContent .= $buildDetailRowsXml('Last Month (' . $lastMonthStart . ' to ' . $lastMonthEnd . ')', $lastMonthData['breachRows']);
            $xlsContent .= '</Table></Worksheet>';
            $xlsContent .= '</Workbook>';

            $csvDir = public_path('csvAttech');
            if (!is_dir($csvDir)) {
                @mkdir($csvDir, 0755, true);
            }

            $fileName = 'HPSM_TT_Delay_Report.xls';
            $filePath = $csvDir . DIRECTORY_SEPARATOR . $fileName;
            file_put_contents($filePath, $xlsContent);

            $to = "pratyush.srivastava@vodafoneidea.com,pulin.mishra@cloudcatch.co,ankit.singh@cloudcatch.co,prakash.kumar@cloudcatch.co,roshan.gawade@cloudcatch.co,srinivasan.ramakrishnan@vodafoneidea.com,manish.m1@vodafoneidea.com,dhirendra.pratap1@vodafoneidea.com,SNOC-PUN-INM.INFRA@vodafoneidea.com,mahadev.shahane2@vodafoneidea.com,omkargovind.biradar48@vodafoneidea.com";
            //$to = "ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co";
            $cc = "ankit.singh@cloudcatch.co,sneharajgure11@gmail.com";
            // $to = "sneharajgure11@gmail.com";
            // $cc = "sneharajgure11@gmail.com";
            $subject = 'Daily HPSM TT Delay Report ' . date('Y-m-d');
            $attachments = $fileName;


            // pass full file system path so remote SSH mail script can locate the file
            $response = CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $mail_content,
                $attachments
            );
            sleep(3);
            echo  $mail_content;
        } catch (\Throwable $th) {
            \Log::error('Error in dailyAutoMail: ' . $th->getMessage(), [
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            return response()->json(['error' => $th->getMessage()], 500);
        }
    }


    public function totalCallsInitiatedForTTCreated()
    {
        try {
            $yesterday = \Carbon\Carbon::yesterday()->toDateString();

            // Query to get aggregated counts for email summary
            $callData = DB::table('call_history as ch')
                ->join('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
                ->whereDate('mtx.CREATED_AT', $yesterday)
                ->whereNotNull('mtx.rca_name')
                ->whereIn('ch.person_level', ['L1', 'L2', 'L3', 'L4', 'L5', 'L6', 'L8'])
                ->whereIn('mtx.rca_name', [
                    'RCA: AC_FAIL',
                    'RCA: DG_FAIL_TO_START',
                    'RCA: FIRE_AND_SMOKE',
                    'RCA: HIGH_ROOM_TEMPERATURE',
                    'RCA: LOW_BATTERY',
                    'RCA: RECTIFIER_FAIL'
                ])
                ->select(
                    'mtx.rca_name',
                    'ch.person_level',
                    DB::raw('COUNT(*) as call_count')
                )
                ->groupBy('mtx.rca_name', 'ch.person_level')
                ->get();

            // Query to get detailed call records for CSV
            $detailedCallData = DB::table('call_history as ch')
                ->join('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
                ->whereDate('mtx.CREATED_AT', $yesterday)
                ->whereNotNull('mtx.rca_name')
                ->whereIn('ch.person_level', ['L1', 'L2', 'L3', 'L4', 'L5', 'L6', 'L8'])
                ->whereIn('mtx.rca_name', [
                    'RCA: AC_FAIL',
                    'RCA: DG_FAIL_TO_START',
                    'RCA: FIRE_AND_SMOKE',
                    'RCA: HIGH_ROOM_TEMPERATURE',
                    'RCA: LOW_BATTERY',
                    'RCA: RECTIFIER_FAIL'
                ])
                ->select(
                    'mtx.rca_name',
                    'mtx.MTX_HPSM_TT',
                    'mtx.MTX_NSSID',
                    'mtx.MTX_SITE_NAME',
                    'mtx.MTX_SPAN_CIR_NAME',
                    'ch.person_level',
                    'ch.caller_name',
                    'ch.caller_number',
                    'ch.call_duration',
                    'ch.created_at as call_time',
                    'ch.call_id',
                    'ch.HPSM_TT'
                )
                ->orderBy('mtx.rca_name')
                ->orderBy('ch.person_level')
                ->orderBy('ch.created_at')
                ->get();

            // Initialize data structure for all alarm types
            $alarmTypes = [
                'RCA: AC_FAIL',
                'RCA: DG_FAIL_TO_START',
                'RCA: FIRE_AND_SMOKE',
                'RCA: HIGH_ROOM_TEMPERATURE',
                'RCA: LOW_BATTERY',
                'RCA: RECTIFIER_FAIL'
            ];

            $personLevels = ['L1', 'L2', 'L3', 'L4', 'L5', 'L6', 'L8'];
            $reportData = [];

            // Initialize all alarm types with zero counts
            foreach ($alarmTypes as $alarm) {
                $reportData[$alarm] = [
                    'L1' => 0,
                    'L2' => 0,
                    'L3' => 0,
                    'L4' => 0,
                    'L5' => 0,
                    'L6' => 0,
                    'L8' => 0,
                ];
            }

            // Fill in actual counts from query results
            foreach ($callData as $row) {
                $rcaName = $row->rca_name;
                $personLevel = $row->person_level;
                $callCount = $row->call_count;

                // Only process if rca_name exists in our report and person_level is valid
                if (isset($reportData[$rcaName]) && $personLevel && isset($reportData[$rcaName][$personLevel])) {
                    $reportData[$rcaName][$personLevel] = $callCount;
                }
            }

            // Calculate grand totals for email summary
            $grandTotals = [
                'L1' => 0,
                'L2' => 0,
                'L3' => 0,
                'L4' => 0,
                'L5' => 0,
                'L6' => 0,
                'L8' => 0,
            ];

            // Calculate grand totals from reportData
            foreach ($alarmTypes as $alarm) {
                if (isset($reportData[$alarm])) {
                    foreach ($personLevels as $level) {
                        $grandTotals[$level] += $reportData[$alarm][$level] ?? 0;
                    }
                }
            }

            // Calculate grand total sum
            $grandTotalSum = array_sum($grandTotals);

            // Create CSV file with detailed records
            $csvDir = public_path('csvAttech');

            if (!is_dir($csvDir)) {
                @mkdir($csvDir, 0755, true);
            }

            // $fileName = 'Total_Calls_Initiated_For_TT_Created_' . date('Y-m-d') . '.csv';
            // $filePath = $csvDir . DIRECTORY_SEPARATOR . $fileName;
            // $fh = fopen($filePath, 'w');

            $fileName = 'total_calls_initiated.csv';

            $filePath = $csvDir . DIRECTORY_SEPARATOR . $fileName;
            $fh = fopen($filePath, 'w');



            // Write CSV headers for detailed records
            fputcsv($fh, [
                'Alarm Name',
                'HPSM TT',
                'NSS ID',
                'Site Name',
                'Circle',
                'Person Level',
                'Caller Name',
                'Caller Number',
                'Call Duration',
                'Call Time',
                'Call ID'
            ]);

            // Write detailed call records
            foreach ($detailedCallData as $call) {
                // Extract person level number (L1 -> 1, L2 -> 2, etc.)
                $personLevelNum = str_replace('L', '', $call->person_level);

                // Format call time
                $callTime = $call->call_time ? \Carbon\Carbon::parse($call->call_time)->format('Y-m-d H:i:s') : '';

                fputcsv($fh, [
                    $call->rca_name ?? '',
                    $call->MTX_HPSM_TT ?? '',
                    $call->MTX_NSSID ?? '',
                    $call->MTX_SITE_NAME ?? '',
                    $call->MTX_SPAN_CIR_NAME ?? '',
                    $personLevelNum,
                    $call->caller_name ?? '',
                    $call->caller_number ?? '',
                    $call->call_duration ?? '',
                    $callTime,
                    $call->call_id ?? ''
                ]);
            }

            fclose($fh);

            // Build HTML email content
            $mail_content = '
        <html>
        <head>
            <style>
                body { font-family: Arial, Helvetica, sans-serif; background-color: #f0f0f0; }
                .container { margin: 0 auto; padding: 20px; background-color: #fff; border-radius: 5px; }
                table { width: 100%; border-collapse: collapse; border: 1px solid #ccc; margin-bottom: 10px; font-size:11px; }
                th, td { border: 1px solid #ccc; padding: 8px; text-align: center; }
                .firstHeader{ background-color:#17A2B8; color:#fff; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="firstHeader" style="padding: 10px; font-weight: bold; text-align:center; margin-bottom:8px;">
                    Total calls initiated for TT created - ' . $yesterday . '
                </div>
                <table>
                    <tr class="firstHeader">
                        <th>Alarm Name</th>
                        <th>Person 1</th>
                        <th>Person 2</th>
                        <th>Person 3</th>
                        <th>Person 4</th>
                        <th>Person 5</th>
                        <th>Person 6</th>
                        <th>Person 8</th>
                        <th>Grand Total</th>
                    </tr>';

            // Add data rows
            foreach ($alarmTypes as $alarm) {
                $rowData = $reportData[$alarm];
                $rowTotal = array_sum($rowData);

                $mail_content .= '<tr>';
                $mail_content .= '<td>' . $alarm . '</td>';
                $mail_content .= '<td>' . ($rowData['L1'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($rowData['L2'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($rowData['L3'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($rowData['L4'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($rowData['L5'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($rowData['L6'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($rowData['L8'] ?: '') . '</td>';
                $mail_content .= '<td>' . $rowTotal . '</td>';
                $mail_content .= '</tr>';
            }

            // Add grand total row
            $mail_content .= '<tr class="firstHeader">';
            $mail_content .= '<td>Grand Total</td>';
            $mail_content .= '<td>' . ($grandTotals['L1'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L2'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L3'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L4'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L5'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L6'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L8'] ?: '') . '</td>';
            $mail_content .= '<td>' . $grandTotalSum . '</td>';
            $mail_content .= '</tr>';

            $mail_content .= '
                </table>
                <p>
                    <br><br>Regards,<br>
                    CloudCatch MTX SmartDesk Team
                    <br>Note: This is a system-generated mail. Please do not reply.
                </p>
            </div>
        </body>
        </html>';

            // Email configuration
            // $to = "pratyush.srivastava@vodafoneidea.com,pulin.mishra@cloudcatch.co,ankit.singh@cloudcatch.co,prakash.kumar@cloudcatch.co,roshan.gawade@cloudcatch.co,srinivasan.ramakrishnan@vodafoneidea.com,manish.m1@vodafoneidea.com,dhirendra.pratap1@vodafoneidea.com,SNOC-PUN-INM.INFRA@vodafoneidea.com,mahadev.shahane2@vodafoneidea.com,omkargovind.biradar48@vodafoneidea.com";
            $to = "ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co";
            $cc = "ankit.singh@cloudcatch.co";
            $subject = 'Total calls initiated for TT created - ' . date('Y-m-d');
            $attachments = 'total_calls_initiated.csv';
            sleep(3);
            echo  $mail_content;
            // Send email with CSV attachment
            $response = CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $mail_content,
                $attachments
            );

            return "Total calls initiated for TT created mail sent successfully";
        } catch (\Throwable $th) {
            \Log::error('Error in totalCallsInitiatedForTTCreated: ' . $th->getMessage(), [
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            return response()->json(['error' => $th->getMessage()], 500);
        }
    }

    public function ttClosedWithDurationRange()
    {
        try {
            $yesterday = \Carbon\Carbon::yesterday()->toDateString();

            // Alarm types to include in report
            $alarmTypes = [
                'RCA: AC_FAIL',
                'RCA: DG_FAIL_TO_START',
                'RCA: FIRE_AND_SMOKE',
                'RCA: HIGH_ROOM_TEMPERATURE',
                'RCA: LOW_BATTERY',
                'RCA: RECTIFIER_FAIL'
            ];

            // Query closed TTs where ClosedTime is yesterday
            $closedTTs = DB::table('mtx_tbl_nds_alarm as mtx')
                ->whereDate('mtx.ClosedTime', $yesterday)
                ->whereNotNull('mtx.ClosedTime')
                ->whereNotNull('mtx.rca_name')
                ->whereNotNull('mtx.CREATED_AT')
                ->whereIn('mtx.rca_name', $alarmTypes)
                ->select(
                    'mtx.id',
                    'mtx.rca_name',
                    'mtx.MTX_HPSM_TT',
                    'mtx.MTX_NSSID',
                    'mtx.MTX_SITE_NAME',
                    'mtx.MTX_SPAN_CIR_NAME',
                    'mtx.CREATED_AT',
                    'mtx.ClosedTime',
                    DB::raw('TIMESTAMPDIFF(MINUTE, mtx.CREATED_AT, mtx.ClosedTime) as duration_minutes')
                )
                ->get();

            // Initialize report data structure
            $reportData = [];
            foreach ($alarmTypes as $alarm) {
                $reportData[$alarm] = [
                    'less_than_5' => 0,
                    '5_to_10' => 0,
                    '10_to_20' => 0,
                    'more_than_20' => 0,
                    'total' => 0
                ];
            }

            // Process each closed TT and categorize by duration
            $detailedRecords = [];
            foreach ($closedTTs as $tt) {
                $durationMinutes = $tt->duration_minutes ?? 0;
                $rcaName = $tt->rca_name;

                if (!isset($reportData[$rcaName])) {
                    continue;
                }

                // Categorize into duration ranges
                $durationRange = '';
                if ($durationMinutes < 5) {
                    $reportData[$rcaName]['less_than_5']++;
                    $durationRange = '<5 min';
                } elseif ($durationMinutes >= 5 && $durationMinutes < 10) {
                    $reportData[$rcaName]['5_to_10']++;
                    $durationRange = '5 to 10 Min';
                } elseif ($durationMinutes >= 10 && $durationMinutes < 20) {
                    $reportData[$rcaName]['10_to_20']++;
                    $durationRange = '10 to 20 Min';
                } else {
                    $reportData[$rcaName]['more_than_20']++;
                    $durationRange = '>20 min';
                }

                $reportData[$rcaName]['total']++;

                // Store detailed record for CSV
                $detailedRecords[] = [
                    'rca_name' => $rcaName,
                    'MTX_HPSM_TT' => $tt->MTX_HPSM_TT,
                    'MTX_NSSID' => $tt->MTX_NSSID,
                    'MTX_SITE_NAME' => $tt->MTX_SITE_NAME,
                    'MTX_SPAN_CIR_NAME' => $tt->MTX_SPAN_CIR_NAME,
                    'CREATED_AT' => $tt->CREATED_AT,
                    'ClosedTime' => $tt->ClosedTime,
                    'duration_minutes' => $durationMinutes,
                    'duration_range' => $durationRange
                ];
            }

            // Calculate grand totals
            $grandTotals = [
                'less_than_5' => 0,
                '5_to_10' => 0,
                '10_to_20' => 0,
                'more_than_20' => 0,
                'total' => 0
            ];

            foreach ($alarmTypes as $alarm) {
                $grandTotals['less_than_5'] += $reportData[$alarm]['less_than_5'];
                $grandTotals['5_to_10'] += $reportData[$alarm]['5_to_10'];
                $grandTotals['10_to_20'] += $reportData[$alarm]['10_to_20'];
                $grandTotals['more_than_20'] += $reportData[$alarm]['more_than_20'];
                $grandTotals['total'] += $reportData[$alarm]['total'];
            }

            // Create CSV file with detailed records
            $csvDir = public_path('csvAttech');
            if (!is_dir($csvDir)) {
                @mkdir($csvDir, 0755, true);
            }

            $fileName = 'TT_Closed_With_Duration_Range.csv';
            $filePath = $csvDir . DIRECTORY_SEPARATOR . $fileName;
            $fh = fopen($filePath, 'w');


            // Write CSV headers
            fputcsv($fh, [
                'Alarm Name',
                'HPSM TT',
                'NSS ID',
                'Site Name',
                'Circle',
                'TT Created At',
                'TT Closed Time',

                'Duration Range'
            ]);

            // Write detailed records
            foreach ($detailedRecords as $record) {
                $createdAt = $record['CREATED_AT'] ? \Carbon\Carbon::parse($record['CREATED_AT'])->format('Y-m-d H:i:s') : '';
                $closedTime = $record['ClosedTime'] ? \Carbon\Carbon::parse($record['ClosedTime'])->format('Y-m-d H:i:s') : '';

                fputcsv($fh, [
                    $record['rca_name'],
                    $record['MTX_HPSM_TT'],
                    $record['MTX_NSSID'],
                    $record['MTX_SITE_NAME'],
                    $record['MTX_SPAN_CIR_NAME'],
                    $createdAt,
                    $closedTime,

                    $record['duration_range']
                ]);
            }

            fclose($fh);

            // Build HTML email content
            $mail_content = '
        <html>
        <head>
            <style>
                body { font-family: Arial, Helvetica, sans-serif; background-color: #f0f0f0; }
                .container { margin: 0 auto; padding: 20px; background-color: #fff; border-radius: 5px; }
                table { width: 100%; border-collapse: collapse; border: 1px solid #ccc; margin-bottom: 10px; font-size:11px; }
                th, td { border: 1px solid #ccc; padding: 8px; text-align: center; }
                .firstHeader{ background-color:#17A2B8; color:#fff; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="firstHeader" style="padding: 10px; font-weight: bold; text-align:center; margin-bottom:8px;">
                    TT closed with period of duration range - ' . $yesterday . '
                </div>
                <table>
                    <tr class="firstHeader">
                        <th>Alarm Name</th>
                        <th><5 min</th>
                        <th>5 to 10 Min</th>
                        <th>10 to 20 Min</th>
                        <th>>20 min</th>
                        <th>Grand Total</th>
                    </tr>';

            // Add data rows
            foreach ($alarmTypes as $alarm) {
                $data = $reportData[$alarm];
                $mail_content .= '<tr>';
                $mail_content .= '<td>' . $alarm . '</td>';
                $mail_content .= '<td>' . ($data['less_than_5'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['5_to_10'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['10_to_20'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['more_than_20'] ?: '') . '</td>';
                $mail_content .= '<td>' . $data['total'] . '</td>';
                $mail_content .= '</tr>';
            }

            // Add grand total row
            $mail_content .= '<tr class="firstHeader">';
            $mail_content .= '<td>Grand Total</td>';
            $mail_content .= '<td>' . ($grandTotals['less_than_5'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['5_to_10'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['10_to_20'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['more_than_20'] ?: '') . '</td>';
            $mail_content .= '<td>' . $grandTotals['total'] . '</td>';
            $mail_content .= '</tr>';

            $mail_content .= '
                </table>
                <p>
                    <br><br>Regards,<br>
                    CloudCatch MTX SmartDesk Team
                    <br>Note: This is a system-generated mail. Please do not reply.
                </p>
            </div>
        </body>
        </html>';

            // Email configuration
            //$to = "pratyush.srivastava@vodafoneidea.com,pulin.mishra@cloudcatch.co,ankit.singh@cloudcatch.co,prakash.kumar@cloudcatch.co,roshan.gawade@cloudcatch.co,srinivasan.ramakrishnan@vodafoneidea.com,manish.m1@vodafoneidea.com,dhirendra.pratap1@vodafoneidea.com,SNOC-PUN-INM.INFRA@vodafoneidea.com,mahadev.shahane2@vodafoneidea.com,omkargovind.biradar48@vodafoneidea.com";
            $to = "ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co";
            $cc = "ankit.singh@cloudcatch.co";
            $subject = 'TT closed with period of duration range - ' . date('Y-m-d');
            $attachments = 'TT_Closed_With_Duration_Range.csv';

            // Send email with CSV attachment
            $response = CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $mail_content,
                $attachments
            );

            sleep(3);
            echo  $mail_content;
        } catch (\Throwable $th) {
            \Log::error('Error in ttClosedWithDurationRange: ' . $th->getMessage(), [
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            return response()->json(['error' => $th->getMessage()], 500);
        }
    }

    public function numberOfCallsInitiatedForTTClosedWithDurationRange()
    {
        try {
            $yesterday = \Carbon\Carbon::yesterday()->toDateString();

            // Alarm types to include in report
            $alarmTypes = [
                'RCA: AC_FAIL',
                'RCA: DG_FAIL_TO_START',
                'RCA: FIRE_AND_SMOKE',
                'RCA: HIGH_ROOM_TEMPERATURE',
                'RCA: LOW_BATTERY',
                'RCA: RECTIFIER_FAIL'
            ];

            // Query to get calls for closed TTs with duration calculation
            // Join call_history with mtx_tbl_nds_alarm where TT was closed yesterday

            $callsForClosedTTs = DB::table('call_history as ch')
                ->join('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
                ->whereDate('mtx.ClosedTime', $yesterday)
                ->whereNotNull('mtx.ClosedTime')
                ->whereNotNull('mtx.rca_name')
                ->whereNotNull('mtx.CREATED_AT')
                ->whereIn('mtx.rca_name', $alarmTypes)
                ->select(
                    'mtx.MTX_UT_ID',
                    'mtx.rca_name',
                    'mtx.MTX_HPSM_TT',
                    'mtx.MTX_NSSID',
                    'mtx.MTX_SITE_NAME',
                    'mtx.MTX_SPAN_CIR_NAME',
                    'mtx.CREATED_AT',
                    'mtx.ClosedTime',

                    // ✅ aggregate call fields (ANY one call per TT)
                    DB::raw('MIN(ch.call_history_id) as call_history_id'),
                    DB::raw('MIN(ch.caller_name) as caller_name'),
                    DB::raw('MIN(ch.caller_number) as caller_number'),
                    DB::raw('MIN(ch.call_duration) as call_duration'),
                    DB::raw('MIN(ch.created_at) as call_time'),
                    DB::raw('MIN(ch.call_id) as call_id'),
                    DB::raw('MIN(ch.HPSM_TT) as HPSM_TT'),
                    DB::raw('MIN(ch.person_level) as person_level'),

                    // ✅ TT duration
                    DB::raw('TIMESTAMPDIFF(MINUTE, mtx.CREATED_AT, mtx.ClosedTime) as duration_minutes')
                )
                ->groupBy(
                    'mtx.MTX_UT_ID',
                    'mtx.rca_name',
                    'mtx.MTX_HPSM_TT',
                    'mtx.MTX_NSSID',
                    'mtx.MTX_SITE_NAME',
                    'mtx.MTX_SPAN_CIR_NAME',
                    'mtx.CREATED_AT',
                    'mtx.ClosedTime'
                )
                ->orderBy('mtx.rca_name')
                ->orderBy('mtx.MTX_HPSM_TT')
                ->get();

            // Initialize report data structure
            $reportData = [];
            foreach ($alarmTypes as $alarm) {
                $reportData[$alarm] = [
                    'less_than_5' => 0,
                    '5_to_10' => 0,
                    '10_to_20' => 0,
                    'more_than_20' => 0,
                    'total' => 0
                ];
            }

            // Process each call and categorize by duration range of its TT
            $detailedRecords = [];
            foreach ($callsForClosedTTs as $call) {
                $durationMinutes = $call->duration_minutes ?? 0;
                $rcaName = $call->rca_name;

                if (!isset($reportData[$rcaName])) {
                    continue;
                }

                // Categorize into duration ranges based on TT closure duration
                $durationRange = '';
                if ($durationMinutes < 5) {
                    $reportData[$rcaName]['less_than_5']++;
                    $durationRange = '<5 min';
                } elseif ($durationMinutes >= 5 && $durationMinutes < 10) {
                    $reportData[$rcaName]['5_to_10']++;
                    $durationRange = '5 to 10 Min';
                } elseif ($durationMinutes >= 10 && $durationMinutes < 20) {
                    $reportData[$rcaName]['10_to_20']++;
                    $durationRange = '10 to 20 Min';
                } else {
                    $reportData[$rcaName]['more_than_20']++;
                    $durationRange = '>20 min';
                }

                $reportData[$rcaName]['total']++;

                // Store detailed record for CSV
                $createdAt = $call->CREATED_AT ? \Carbon\Carbon::parse($call->CREATED_AT)->format('Y-m-d H:i:s') : '';
                $closedTime = $call->ClosedTime ? \Carbon\Carbon::parse($call->ClosedTime)->format('Y-m-d H:i:s') : '';
                $callTime = $call->call_time ? \Carbon\Carbon::parse($call->call_time)->format('Y-m-d H:i:s') : '';

                $detailedRecords[] = [
                    'rca_name' => $rcaName,
                    'MTX_HPSM_TT' => $call->MTX_HPSM_TT,
                    'MTX_NSSID' => $call->MTX_NSSID,
                    'MTX_SITE_NAME' => $call->MTX_SITE_NAME,
                    'MTX_SPAN_CIR_NAME' => $call->MTX_SPAN_CIR_NAME,
                    'TT_CREATED_AT' => $createdAt,
                    'TT_ClosedTime' => $closedTime,
                    'duration_minutes' => $durationMinutes,
                    'duration_range' => $durationRange,
                    'call_history_id' => $call->call_history_id,
                    'caller_name' => $call->caller_name,
                    'caller_number' => $call->caller_number,
                    'call_duration' => $call->call_duration,
                    'call_time' => $callTime,
                    'call_id' => $call->call_id,
                    'person_level' => $call->person_level
                ];
            }

            // Calculate grand totals
            $grandTotals = [
                'less_than_5' => 0,
                '5_to_10' => 0,
                '10_to_20' => 0,
                'more_than_20' => 0,
                'total' => 0
            ];

            foreach ($alarmTypes as $alarm) {
                $grandTotals['less_than_5'] += $reportData[$alarm]['less_than_5'];
                $grandTotals['5_to_10'] += $reportData[$alarm]['5_to_10'];
                $grandTotals['10_to_20'] += $reportData[$alarm]['10_to_20'];
                $grandTotals['more_than_20'] += $reportData[$alarm]['more_than_20'];
                $grandTotals['total'] += $reportData[$alarm]['total'];
            }

            // Create CSV file with detailed records
            $csvDir = public_path('csvAttech');
            if (!is_dir($csvDir)) {
                @mkdir($csvDir, 0755, true);
            }

            $fileName = 'Number_Of_Calls_Initiated_For_TT_Closed_With_Duration_Range.csv';
            $filePath = $csvDir . DIRECTORY_SEPARATOR . $fileName;
            $fh = fopen($filePath, 'w');

            // Write CSV headers
            fputcsv($fh, [
                'Alarm Name',
                'HPSM TT',
                'NSS ID',
                'Site Name',
                'Circle',
                'TT Created At',
                'TT Closed Time',
                'Duration (Minutes)',
                'Duration Range',
                'Call History ID',
                'Caller Name',
                'Caller Number',
                'Call Duration',
                'Call Time',
                'Call ID',
                'Person Level'
            ]);

            // Write detailed records
            foreach ($detailedRecords as $record) {
                fputcsv($fh, [
                    $record['rca_name'],
                    $record['MTX_HPSM_TT'],
                    $record['MTX_NSSID'],
                    $record['MTX_SITE_NAME'],
                    $record['MTX_SPAN_CIR_NAME'],
                    $record['TT_CREATED_AT'],
                    $record['TT_ClosedTime'],
                    $record['duration_minutes'],
                    $record['duration_range'],
                    $record['call_history_id'],
                    $record['caller_name'],
                    $record['caller_number'],
                    $record['call_duration'],
                    $record['call_time'],
                    $record['call_id'],
                    $record['person_level']
                ]);
            }

            fclose($fh);

            // Build HTML email content
            $mail_content = '
        <html>
        <head>
            <style>
                body { font-family: Arial, Helvetica, sans-serif; background-color: #f0f0f0; }
                .container { margin: 0 auto; padding: 20px; background-color: #fff; border-radius: 5px; }
                table { width: 100%; border-collapse: collapse; border: 1px solid #ccc; margin-bottom: 10px; font-size:11px; }
                th, td { border: 1px solid #ccc; padding: 8px; text-align: center; }
                .firstHeader{ background-color:#17A2B8; color:#fff; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="firstHeader" style="padding: 10px; font-weight: bold; text-align:center; margin-bottom:8px;">
                    Number of calls initiated for TT closed with period of duration range - ' . $yesterday . '
                </div>
                <table>
                    <tr class="firstHeader">
                        <th>Alarm Name</th>
                        <th><5 min</th>
                        <th>5 to 10 Min</th>
                        <th>10 to 20 Min</th>
                        <th>>20 min</th>
                        <th>Grand Total</th>
                    </tr>';

            // Add data rows
            foreach ($alarmTypes as $alarm) {
                $data = $reportData[$alarm];
                $mail_content .= '<tr>';
                $mail_content .= '<td>' . $alarm . '</td>';
                $mail_content .= '<td>' . ($data['less_than_5'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['5_to_10'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['10_to_20'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['more_than_20'] ?: '') . '</td>';
                $mail_content .= '<td>' . $data['total'] . '</td>';
                $mail_content .= '</tr>';
            }

            // Add grand total row
            $mail_content .= '<tr class="firstHeader">';
            $mail_content .= '<td>Grand Total</td>';
            $mail_content .= '<td>' . ($grandTotals['less_than_5'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['5_to_10'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['10_to_20'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['more_than_20'] ?: '') . '</td>';
            $mail_content .= '<td>' . $grandTotals['total'] . '</td>';
            $mail_content .= '</tr>';

            $mail_content .= '
                </table>
                <p>
                    <br><br>Regards,<br>
                    CloudCatch MTX SmartDesk Team
                    <br>Note: This is a system-generated mail. Please do not reply.
                </p>
            </div>
        </body>
        </html>';

            // Email configuration
            //$to = "pratyush.srivastava@vodafoneidea.com,pulin.mishra@cloudcatch.co,ankit.singh@cloudcatch.co,prakash.kumar@cloudcatch.co,roshan.gawade@cloudcatch.co,srinivasan.ramakrishnan@vodafoneidea.com,manish.m1@vodafoneidea.com,dhirendra.pratap1@vodafoneidea.com,SNOC-PUN-INM.INFRA@vodafoneidea.com,mahadev.shahane2@vodafoneidea.com,omkargovind.biradar48@vodafoneidea.com";
            $to = "ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co";
            $cc = "ankit.singh@cloudcatch.co";
            $subject = 'Number of calls initiated for TT closed with period of duration range - ' . date('Y-m-d');
            $attachments = 'Number_Of_Calls_Initiated_For_TT_Closed_With_Duration_Range.csv';

            // Send email with CSV attachment
            $response = CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $mail_content,
                $attachments
            );

            sleep(3);
            echo  $mail_content;
            //            return "Number of calls initiated for TT closed with duration range mail sent successfully";

        } catch (\Throwable $th) {
            \Log::error('Error in numberOfCallsInitiatedForTTClosedWithDurationRange: ' . $th->getMessage(), [
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            return response()->json(['error' => $th->getMessage()], 500);
        }
    }

    public function ttsForWhichCallsInitiatedTillLevel4ForHubSites()
    {
        try {
            $yesterday = \Carbon\Carbon::yesterday()->toDateString();

            // Alarm types to include in report
            $alarmTypes = [
                'RCA: AC_FAIL',
                'RCA: DG_FAIL_TO_START',
                'RCA: FIRE_AND_SMOKE',
                'RCA: HIGH_ROOM_TEMPERATURE',
                'RCA: LOW_BATTERY',
                'RCA: RECTIFIER_FAIL'
            ];

            // Query to find maximum person_level where calls were initiated for each TT
            // Filter by Hub Sites (SITE_TYPE = 'HUB')
            // First, get TTs with their max call level using a subquery
            $maxCallLevelsSubquery = DB::table('call_history as ch')
                ->join('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
                ->whereDate('mtx.CREATED_AT', $yesterday)
                ->whereNotNull('mtx.rca_name')
                ->whereIn('mtx.rca_name', $alarmTypes)
                ->whereIn('ch.person_level', ['L1', 'L2', 'L3', 'L4', 'L5', 'L6'])
                ->select(
                    'mtx.MTX_UT_ID',
                    DB::raw('MAX(CAST(SUBSTRING(ch.person_level, 2) AS UNSIGNED)) as max_level')
                )
                ->groupBy('mtx.MTX_UT_ID');

            // Join with escalation matrix to filter Hub sites
            $maxCallLevels = DB::table('mtx_tbl_nds_alarm as mtx')
                ->joinSub($maxCallLevelsSubquery, 'max_levels', function ($join) {
                    $join->on('mtx.MTX_UT_ID', '=', 'max_levels.MTX_UT_ID');
                })
                ->join('tbl_esclation_matrix as em', 'mtx.MTX_NSSID', '=', 'em.NSS_ID')
                ->where('em.SITE_TYPE', 'HUB')
                ->select(
                    'mtx.MTX_UT_ID',
                    'mtx.rca_name',
                    'mtx.MTX_HPSM_TT',
                    'mtx.MTX_NSSID',
                    'mtx.MTX_SITE_NAME',
                    'mtx.MTX_SPAN_CIR_NAME',
                    'mtx.CREATED_AT',
                    'max_levels.max_level'
                )
                ->get();

            // Initialize report data structure
            $reportData = [];
            foreach ($alarmTypes as $alarm) {
                $reportData[$alarm] = [
                    'L1' => 0,
                    'L2' => 0,
                    'L3' => 0,
                    'L4' => 0,
                    'L5' => 0,
                    'L6' => 0,
                    'total' => 0
                ];
            }

            // Process each TT and count by maximum level reached
            $detailedRecords = [];
            foreach ($maxCallLevels as $tt) {
                $maxLevel = $tt->max_level ?? 0;
                $rcaName = $tt->rca_name;

                if (!isset($reportData[$rcaName]) || $maxLevel < 1 || $maxLevel > 6) {
                    continue;
                }

                // Count TT in the maximum level column
                $levelKey = 'L' . $maxLevel;
                if (isset($reportData[$rcaName][$levelKey])) {
                    $reportData[$rcaName][$levelKey]++;
                    $reportData[$rcaName]['total']++;
                }

                // Store detailed record for CSV
                $detailedRecords[] = [
                    'rca_name' => $rcaName,
                    'MTX_HPSM_TT' => $tt->MTX_HPSM_TT,
                    'MTX_NSSID' => $tt->MTX_NSSID,
                    'MTX_SITE_NAME' => $tt->MTX_SITE_NAME,
                    'MTX_SPAN_CIR_NAME' => $tt->MTX_SPAN_CIR_NAME,
                    'CREATED_AT' => $tt->CREATED_AT ? \Carbon\Carbon::parse($tt->CREATED_AT)->format('Y-m-d H:i:s') : '',
                    'max_level_reached' => $maxLevel
                ];
            }

            // Calculate grand totals
            $grandTotals = [
                'L1' => 0,
                'L2' => 0,
                'L3' => 0,
                'L4' => 0,
                'L5' => 0,
                'L6' => 0,
                'total' => 0
            ];

            foreach ($alarmTypes as $alarm) {
                foreach (['L1', 'L2', 'L3', 'L4', 'L5', 'L6'] as $level) {
                    $grandTotals[$level] += $reportData[$alarm][$level] ?? 0;
                }
                $grandTotals['total'] += $reportData[$alarm]['total'] ?? 0;
            }

            // Create CSV file with detailed records
            $csvDir = public_path('csvAttech');
            if (!is_dir($csvDir)) {
                @mkdir($csvDir, 0755, true);
            }

            $fileName = 'TTs_For_Which_Calls_Initiated_Till_Level_4_For_Hub_Sites.csv';
            $filePath = $csvDir . DIRECTORY_SEPARATOR . $fileName;
            $fh = fopen($filePath, 'w');



            // Write CSV headers
            fputcsv($fh, [
                'Alarm Name',
                'HPSM TT',
                'NSS ID',
                'Site Name',
                'Circle',
                'TT Created At',
                'Max Level Reached'
            ]);

            // Write detailed records
            foreach ($detailedRecords as $record) {
                fputcsv($fh, [
                    $record['rca_name'],
                    $record['MTX_HPSM_TT'],
                    $record['MTX_NSSID'],
                    $record['MTX_SITE_NAME'],
                    $record['MTX_SPAN_CIR_NAME'],
                    $record['CREATED_AT'],
                    $record['max_level_reached']
                ]);
            }

            fclose($fh);

            // Build HTML email content
            $mail_content = '
        <html>
        <head>
            <style>
                body { font-family: Arial, Helvetica, sans-serif; background-color: #f0f0f0; }
                .container { margin: 0 auto; padding: 20px; background-color: #fff; border-radius: 5px; }
                table { width: 100%; border-collapse: collapse; border: 1px solid #ccc; margin-bottom: 10px; font-size:11px; }
                th, td { border: 1px solid #ccc; padding: 8px; text-align: center; }
                .firstHeader{ background-color:#17A2B8; color:#fff; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="firstHeader" style="padding: 10px; font-weight: bold; text-align:center; margin-bottom:8px;">
                    TTs for which calls initiated till Level 4 for Hub Sites - ' . $yesterday . '
                </div>
                <table>
                    <tr class="firstHeader">
                        <th>Alarm Name</th>
                        <th>Person 1</th>
                        <th>Person 2</th>
                        <th>Person 3</th>
                        <th>Person 4</th>
                        <th>Person 5</th>
                        <th>Person 6</th>
                        <th>Grand Total</th>
                    </tr>';

            // Add data rows
            foreach ($alarmTypes as $alarm) {
                $data = $reportData[$alarm];
                $mail_content .= '<tr>';
                $mail_content .= '<td>' . $alarm . '</td>';
                $mail_content .= '<td>' . ($data['L1'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L2'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L3'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L4'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L5'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L6'] ?: '') . '</td>';
                $mail_content .= '<td>' . $data['total'] . '</td>';
                $mail_content .= '</tr>';
            }

            // Add grand total row
            $mail_content .= '<tr class="firstHeader">';
            $mail_content .= '<td>Grand Total</td>';
            $mail_content .= '<td>' . ($grandTotals['L1'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L2'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L3'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L4'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L5'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L6'] ?: '') . '</td>';
            $mail_content .= '<td>' . $grandTotals['total'] . '</td>';
            $mail_content .= '</tr>';

            $mail_content .= '
                </table>
                <p>
                    <br><br>Regards,<br>
                    CloudCatch MTX SmartDesk Team
                    <br>Note: This is a system-generated mail. Please do not reply.
                </p>
            </div>
        </body>
        </html>';

            // Email configuration
            //$to = "pratyush.srivastava@vodafoneidea.com,pulin.mishra@cloudcatch.co,ankit.singh@cloudcatch.co,prakash.kumar@cloudcatch.co,roshan.gawade@cloudcatch.co,srinivasan.ramakrishnan@vodafoneidea.com,manish.m1@vodafoneidea.com,dhirendra.pratap1@vodafoneidea.com,SNOC-PUN-INM.INFRA@vodafoneidea.com,mahadev.shahane2@vodafoneidea.com,omkargovind.biradar48@vodafoneidea.com";
            $to = "ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co";
            $cc = "ankit.singh@cloudcatch.co";
            $subject = 'TTs for which calls initiated till Level 4 for Hub Sites - ' . date('Y-m-d');
            $attachments = 'TTs_For_Which_Calls_Initiated_Till_Level_4_For_Hub_Sites.csv';

            // Send email with CSV attachment
            $response = CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $mail_content,
                $attachments
            );

            sleep(3);
            echo  $mail_content;
        } catch (\Throwable $th) {
            \Log::error('Error in ttsForWhichCallsInitiatedTillLevel4ForHubSites: ' . $th->getMessage(), [
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            return response()->json(['error' => $th->getMessage()], 500);
        }
    }

    public function ttsForWhichCallsInitiatedTillLevel11ForStrategicSites()
    {
        try {
            $yesterday = \Carbon\Carbon::yesterday()->toDateString();

            // Alarm types to include in report
            $alarmTypes = [
                'RCA: AC_FAIL',
                'RCA: DG_FAIL_TO_START',
                'RCA: FIRE_AND_SMOKE',
                'RCA: HIGH_ROOM_TEMPERATURE',
                'RCA: LOW_BATTERY',
                'RCA: RECTIFIER_FAIL'
            ];

            // Query to find maximum person_level where calls were initiated for each TT
            // Filter by Strategic Sites (SITE_TYPE = 'STRATEGIC')
            // Consider levels up to L11, but display only 1,2,3,4,5,6,8
            $maxCallLevelsSubquery = DB::table('call_history as ch')
                ->join('mtx_tbl_nds_alarm as mtx', 'ch.SDTT_ID', '=', 'mtx.MTX_UT_ID')
                ->whereDate('mtx.CREATED_AT', $yesterday)
                ->whereNotNull('mtx.rca_name')
                ->whereIn('mtx.rca_name', $alarmTypes)
                ->whereIn('ch.person_level', ['L1', 'L2', 'L3', 'L4', 'L5', 'L6', 'L7', 'L8', 'L9', 'L10', 'L11'])
                ->select(
                    'mtx.MTX_UT_ID',
                    DB::raw('MAX(CAST(SUBSTRING(ch.person_level, 2) AS UNSIGNED)) as max_level')
                )
                ->groupBy('mtx.MTX_UT_ID');

            // Join with escalation matrix to filter Strategic sites
            $maxCallLevels = DB::table('mtx_tbl_nds_alarm as mtx')
                ->joinSub($maxCallLevelsSubquery, 'max_levels', function ($join) {
                    $join->on('mtx.MTX_UT_ID', '=', 'max_levels.MTX_UT_ID');
                })
                ->join('tbl_esclation_matrix as em', 'mtx.MTX_NSSID', '=', 'em.NSS_ID')
                ->where('em.SITE_TYPE', 'STRATEGIC')
                ->select(
                    'mtx.MTX_UT_ID',
                    'mtx.rca_name',
                    'mtx.MTX_HPSM_TT',
                    'mtx.MTX_NSSID',
                    'mtx.MTX_SITE_NAME',
                    'mtx.MTX_SPAN_CIR_NAME',
                    'mtx.CREATED_AT',
                    'max_levels.max_level'
                )
                ->get();

            // Initialize report data structure (display levels: 1,2,3,4,5,6,8)
            $reportData = [];
            foreach ($alarmTypes as $alarm) {
                $reportData[$alarm] = [
                    'L1' => 0,
                    'L2' => 0,
                    'L3' => 0,
                    'L4' => 0,
                    'L5' => 0,
                    'L6' => 0,
                    'L8' => 0,
                    'total' => 0
                ];
            }

            // Process each TT and count by maximum level reached
            $detailedRecords = [];
            foreach ($maxCallLevels as $tt) {
                $maxLevel = $tt->max_level ?? 0;
                $rcaName = $tt->rca_name;

                if (!isset($reportData[$rcaName]) || $maxLevel < 1) {
                    continue;
                }

                // Count TT in the maximum level column (only display levels 1,2,3,4,5,6,8)
                $displayLevels = [1, 2, 3, 4, 5, 6, 8];
                if (in_array($maxLevel, $displayLevels)) {
                    $levelKey = 'L' . $maxLevel;
                    if (isset($reportData[$rcaName][$levelKey])) {
                        $reportData[$rcaName][$levelKey]++;
                        $reportData[$rcaName]['total']++;
                    }
                }
                // Note: If max level is 7,9,10,11, we still include it in CSV but not in table display

                // Store detailed record for CSV (include all levels up to 11)
                $detailedRecords[] = [
                    'rca_name' => $rcaName,
                    'MTX_HPSM_TT' => $tt->MTX_HPSM_TT,
                    'MTX_NSSID' => $tt->MTX_NSSID,
                    'MTX_SITE_NAME' => $tt->MTX_SITE_NAME,
                    'MTX_SPAN_CIR_NAME' => $tt->MTX_SPAN_CIR_NAME,
                    'CREATED_AT' => $tt->CREATED_AT ? \Carbon\Carbon::parse($tt->CREATED_AT)->format('Y-m-d H:i:s') : '',
                    'max_level_reached' => $maxLevel
                ];
            }

            // Calculate grand totals (only for display levels: 1,2,3,4,5,6,8)
            $grandTotals = [
                'L1' => 0,
                'L2' => 0,
                'L3' => 0,
                'L4' => 0,
                'L5' => 0,
                'L6' => 0,
                'L8' => 0,
                'total' => 0
            ];

            foreach ($alarmTypes as $alarm) {
                foreach (['L1', 'L2', 'L3', 'L4', 'L5', 'L6', 'L8'] as $level) {
                    $grandTotals[$level] += $reportData[$alarm][$level] ?? 0;
                }
                $grandTotals['total'] += $reportData[$alarm]['total'] ?? 0;
            }

            // Create CSV file with detailed records
            $csvDir = public_path('csvAttech');
            if (!is_dir($csvDir)) {
                @mkdir($csvDir, 0755, true);
            }

            $fileName = 'TTs_For_Which_Calls_Initiated_Till_Level_11_For_Strategic_Sites.csv';
            $filePath = $csvDir . DIRECTORY_SEPARATOR . $fileName;
            $fh = fopen($filePath, 'w');

            // Add UTF-8 BOM for Excel compatibility
            fprintf($fh, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Write CSV headers
            fputcsv($fh, [
                'Alarm Name',
                'HPSM TT',
                'NSS ID',
                'Site Name',
                'Circle',
                'TT Created At',
                'Max Level Reached'
            ]);

            // Write detailed records
            foreach ($detailedRecords as $record) {
                fputcsv($fh, [
                    $record['rca_name'],
                    $record['MTX_HPSM_TT'],
                    $record['MTX_NSSID'],
                    $record['MTX_SITE_NAME'],
                    $record['MTX_SPAN_CIR_NAME'],
                    $record['CREATED_AT'],
                    $record['max_level_reached']
                ]);
            }

            fclose($fh);

            // Build HTML email content
            $mail_content = '
        <html>
        <head>
            <style>
                body { font-family: Arial, Helvetica, sans-serif; background-color: #f0f0f0; }
                .container { margin: 0 auto; padding: 20px; background-color: #fff; border-radius: 5px; }
                table { width: 100%; border-collapse: collapse; border: 1px solid #ccc; margin-bottom: 10px; font-size:11px; }
                th, td { border: 1px solid #ccc; padding: 8px; text-align: center; }
                .firstHeader{ background-color:#17A2B8; color:#fff; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="firstHeader" style="padding: 10px; font-weight: bold; text-align:center; margin-bottom:8px;">
                    TTs for which calls initiated till Level 11 for Strategic Sites - ' . $yesterday . '
                </div>
                <table>
                    <tr class="firstHeader">
                        <th>Alarm Name</th>
                        <th>Perosn1</th>
                        <th>Perosn2</th>
                        <th>Perosn3</th>
                        <th>Perosn4</th>
                        <th>Perosn5</th>
                        <th>Perosn6</th>
                        <th>Perosn8</th>
                        <th>Grand Total</th>
                    </tr>';

            // Add data rows
            foreach ($alarmTypes as $alarm) {
                $data = $reportData[$alarm];
                $mail_content .= '<tr>';
                $mail_content .= '<td>' . $alarm . '</td>';
                $mail_content .= '<td>' . ($data['L1'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L2'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L3'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L4'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L5'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L6'] ?: '') . '</td>';
                $mail_content .= '<td>' . ($data['L8'] ?: '') . '</td>';
                $mail_content .= '<td>' . $data['total'] . '</td>';
                $mail_content .= '</tr>';
            }

            // Add grand total row
            $mail_content .= '<tr class="firstHeader">';
            $mail_content .= '<td>Grand Total</td>';
            $mail_content .= '<td>' . ($grandTotals['L1'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L2'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L3'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L4'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L5'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L6'] ?: '') . '</td>';
            $mail_content .= '<td>' . ($grandTotals['L8'] ?: '') . '</td>';
            $mail_content .= '<td>' . $grandTotals['total'] . '</td>';
            $mail_content .= '</tr>';

            $mail_content .= '
                </table>
                <p>
                    <br><br>Regards,<br>
                    CloudCatch MTX SmartDesk Team
                    <br>Note: This is a system-generated mail. Please do not reply.
                </p>
            </div>
        </body>
        </html>';

            // Email configuration
            //$to = "pratyush.srivastava@vodafoneidea.com,pulin.mishra@cloudcatch.co,ankit.singh@cloudcatch.co,prakash.kumar@cloudcatch.co,roshan.gawade@cloudcatch.co,srinivasan.ramakrishnan@vodafoneidea.com,manish.m1@vodafoneidea.com,dhirendra.pratap1@vodafoneidea.com,SNOC-PUN-INM.INFRA@vodafoneidea.com,mahadev.shahane2@vodafoneidea.com,omkargovind.biradar48@vodafoneidea.com";
            $to = "ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co";
            $cc = "ankit.singh@cloudcatch.co";
            $subject = 'TTs for which calls initiated till Level 11 for Strategic Sites - ' . date('Y-m-d');
            $attachments = 'TTs_For_Which_Calls_Initiated_Till_Level_11_For_Strategic_Sites.csv';

            // Send email with CSV attachment
            $response = CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $mail_content,
                $attachments
            );

            sleep(3);
            echo  $mail_content;
        } catch (\Throwable $th) {
            \Log::error('Error in ttsForWhichCallsInitiatedTillLevel11ForStrategicSites: ' . $th->getMessage(), [
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            return response()->json(['error' => $th->getMessage()], 500);
        }
    }

    public function ttCountByCallInitiationStatus()
    {
        try {
            $yesterday = Carbon::yesterday()->toDateString();

            // Alarm types
            $alarmTypes = [
                'RCA: AC_FAIL',
                'RCA: DG_FAIL_TO_START',
                'RCA: FIRE_AND_SMOKE',
                'RCA: HIGH_ROOM_TEMPERATURE',
                'RCA: LOW_BATTERY',
                'RCA: RECTIFIER_FAIL'
            ];

            // Fetch TTs with call history using LEFT JOIN
            $ttsRaw = DB::table('mtx_tbl_nds_alarm as a')
                ->leftJoin('call_history as c', 'c.HPSM_TT', '=', 'a.MTX_HPSM_TT')
                ->select(
                    'a.id',
                    'a.MTX_UT_ID',
                    'a.MTX_HPSM_TT',
                    'a.MTX_NSSID',
                    'a.MTX_SITE_NAME',
                    'a.MTX_SPAN_CIR_NAME',
                    'a.CREATED_AT',
                    'a.rca_name',
                    'c.person_level'
                )
                ->whereDate('a.CREATED_AT', $yesterday)
                ->whereNotNull('a.rca_name')
                ->whereIn('a.rca_name', $alarmTypes)
                ->get();

            // Group TTs and their call levels
            $tts = [];
            foreach ($ttsRaw as $row) {
                $ttId = $row->MTX_HPSM_TT;
                if (!isset($tts[$ttId])) {
                    $tts[$ttId] = [
                        'id' => $row->id,
                        'MTX_UT_ID' => $row->MTX_UT_ID,
                        'MTX_HPSM_TT' => $row->MTX_HPSM_TT,
                        'MTX_NSSID' => $row->MTX_NSSID,
                        'MTX_SITE_NAME' => $row->MTX_SITE_NAME,
                        'MTX_SPAN_CIR_NAME' => $row->MTX_SPAN_CIR_NAME,
                        'CREATED_AT' => $row->CREATED_AT,
                        'rca_name' => $row->rca_name,
                        'callLevels' => [],
                    ];
                }

                if ($row->person_level) {
                    $level = strtoupper(trim($row->person_level));
                    $level = ltrim($level, 'L');
                    $level = (int)$level;
                    if ($level >= 1 && $level <= 11) {
                        $tts[$ttId]['callLevels'][] = $level;
                    }
                }
            }

            // Initialize report
            $reportData = [];
            foreach ($alarmTypes as $alarm) {
                $reportData[$alarm] = [];
                for ($level = 1; $level <= 11; $level++) {
                    $reportData[$alarm]["L{$level}_YES"] = 0;
                    $reportData[$alarm]["L{$level}_NO"] = 0;
                }
                $reportData[$alarm]['total'] = 0;
            }

            $detailedRecords = [];

            foreach ($tts as $tt) {
                $rcaName = $tt['rca_name'];
                if (!isset($reportData[$rcaName])) continue;

                $reportData[$rcaName]['total']++;

                $callLevels = array_unique($tt['callLevels']);
                $levelStatus = [];

                for ($level = 1; $level <= 11; $level++) {
                    if (in_array($level, $callLevels)) {
                        $reportData[$rcaName]["L{$level}_YES"]++;
                        $levelStatus[$level] = 'Yes';
                    } else {
                        $reportData[$rcaName]["L{$level}_NO"]++;
                        $levelStatus[$level] = 'NO';
                    }
                }

                // Store detailed record for CSV
                $detailedRecords[] = [
                    'rca_name' => $rcaName,
                    'MTX_HPSM_TT' => $tt['MTX_HPSM_TT'],
                    'MTX_NSSID' => $tt['MTX_NSSID'],
                    'MTX_SITE_NAME' => $tt['MTX_SITE_NAME'],
                    'MTX_SPAN_CIR_NAME' => $tt['MTX_SPAN_CIR_NAME'],
                    'CREATED_AT' => $tt['CREATED_AT'] ? Carbon::parse($tt['CREATED_AT'])->format('Y-m-d H:i:s') : '',
                    'L1' => $levelStatus[1] ?? 'NO',
                    'L2' => $levelStatus[2] ?? 'NO',
                    'L3' => $levelStatus[3] ?? 'NO',
                    'L4' => $levelStatus[4] ?? 'NO',
                    'L5' => $levelStatus[5] ?? 'NO',
                    'L6' => $levelStatus[6] ?? 'NO',
                    'L7' => $levelStatus[7] ?? 'NO',
                    'L8' => $levelStatus[8] ?? 'NO',
                    'L9' => $levelStatus[9] ?? 'NO',
                    'L10' => $levelStatus[10] ?? 'NO',
                    'L11' => $levelStatus[11] ?? 'NO',
                ];
            }

            // Calculate grand totals
            $grandTotals = [];
            for ($level = 1; $level <= 11; $level++) {
                $grandTotals["L{$level}_YES"] = 0;
                $grandTotals["L{$level}_NO"] = 0;
            }
            $grandTotals['total'] = 0;

            foreach ($alarmTypes as $alarm) {
                for ($level = 1; $level <= 11; $level++) {
                    $grandTotals["L{$level}_YES"] += $reportData[$alarm]["L{$level}_YES"] ?? 0;
                    $grandTotals["L{$level}_NO"] += $reportData[$alarm]["L{$level}_NO"] ?? 0;
                }
                $grandTotals['total'] += $reportData[$alarm]['total'] ?? 0;
            }

            // Create CSV
            $csvDir = public_path('csvAttech');
            if (!is_dir($csvDir)) {
                @mkdir($csvDir, 0755, true);
            }

            $fileName = 'TT_Count_By_Call_Initiation_Status.csv';
            $filePath = $csvDir . DIRECTORY_SEPARATOR . $fileName;
            $fh = fopen($filePath, 'w');

            $csvHeaders = ['Alarm Name', 'HPSM TT', 'NSS ID', 'Site Name', 'Circle', 'TT Created At'];
            for ($level = 1; $level <= 11; $level++) {
                $csvHeaders[] = "Level {$level}";
            }
            fputcsv($fh, $csvHeaders);

            foreach ($detailedRecords as $record) {
                $row = [
                    $record['rca_name'],
                    $record['MTX_HPSM_TT'],
                    $record['MTX_NSSID'],
                    $record['MTX_SITE_NAME'],
                    $record['MTX_SPAN_CIR_NAME'],
                    $record['CREATED_AT']
                ];
                for ($level = 1; $level <= 11; $level++) {
                    $row[] = $record["L{$level}"] ?? 'NO';
                }
                fputcsv($fh, $row);
            }

            fclose($fh);

            // Build HTML email content
            $mail_content = '<html>
            <head>
                <style>
                    body { font-family: Arial, Helvetica, sans-serif; background-color: #f0f0f0; }
                    .container { margin: 0 auto; padding: 20px; background-color: #fff; border-radius: 5px; }
                    table { width: 100%; border-collapse: collapse; border: 1px solid #ccc; margin-bottom: 10px; font-size:10px; }
                    th, td { border: 1px solid #ccc; padding: 5px; text-align: center; }
                    .firstHeader{ background-color:#17A2B8; color:#fff; }
                    .level-header { background-color:#0dcb59; }
                </style>
            </head>
            <body>
                <div class="container">
                    <div class="firstHeader" style="padding: 10px; font-weight: bold; text-align:center; margin-bottom:8px;">
                        TT Count by Call Initiation Status (1-11 Calls Initiated / Yes-No) - ' . $yesterday . '
                    </div>
                    <table>
                        <tr class="firstHeader">
                            <th rowspan="2">Alarm Name</th>';
            for ($level = 1; $level <= 11; $level++) {
                $mail_content .= '<th colspan="2" class="level-header">Level -' . $level . '</th>';
            }
            $mail_content .= '<th rowspan="2">Grand Total</th></tr><tr class="firstHeader">';
            for ($level = 1; $level <= 11; $level++) {
                $mail_content .= '<th>NO</th><th>Yes</th>';
            }
            $mail_content .= '</tr>';

            foreach ($alarmTypes as $alarm) {
                $data = $reportData[$alarm];
                $mail_content .= '<tr>';
                $mail_content .= '<td>' . $alarm . '</td>';
                for ($level = 1; $level <= 11; $level++) {
                    $mail_content .= '<td>' . ($data["L{$level}_NO"] ?: '') . '</td>';
                    $mail_content .= '<td>' . ($data["L{$level}_YES"] ?: '') . '</td>';
                }
                $mail_content .= '<td>' . $data['total'] . '</td>';
                $mail_content .= '</tr>';
            }

            $mail_content .= '<tr class="firstHeader"><td>Grand Total</td>';
            for ($level = 1; $level <= 11; $level++) {
                $mail_content .= '<td>' . ($grandTotals["L{$level}_NO"] ?: '') . '</td>';
                $mail_content .= '<td>' . ($grandTotals["L{$level}_YES"] ?: '') . '</td>';
            }
            $mail_content .= '<td>' . $grandTotals['total'] . '</td></tr>';
            $mail_content .= '</table>
                <p><br><br>Regards,<br>CloudCatch MTX SmartDesk Team<br>Note: This is a system-generated mail. Please do not reply.</p>
                </div>
            </body>
            </html>';

            // Send email
            $to = "ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co";
            $cc = "ankit.singh@cloudcatch.co";
            $subject = 'TT Count by Call Initiation Status (1-11 Calls Initiated / Yes-No) - ' . date('Y-m-d');
            $attachments = $fileName;

            CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $mail_content,
                $attachments
            );

            echo $mail_content;
        } catch (\Throwable $th) {
            \Log::error('Error in ttCountByCallInitiationStatus: ' . $th->getMessage(), [
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            return response()->json(['error' => $th->getMessage()], 500);
        }
    }

    public function exportOpenedTTData(Request $request)
    {
        $cat = $request->query('cat', 'nss');
        $start_date = $request->query('startDate');
        $end_date = $request->query('endDate');
        $priority = $request->query('priority');
        $circle = $request->query('circle');
        $domain = $request->query('domain');

        try {

            $selectColumns = [
                'id',
                'MTX_UT_ID',
                'CATEGORY',
                'Sub_Category',
                'MTX_ALARM_START_DATE',
                'MTX_NSSID',
                'Domain',
                'CREATED_AT',
                'MTX_HPSM_TT',
                'subtype',
                'MTX_PRIORITY',
                'MTX_NODE_NAME',
                'MTX_SITE_NAME',
                'MTX_VENDOR',
                'MTX_SPAN_CIR_NAME',
                'MTX_ZONE',
                'rca_name',
                'MTX_ALARM_ID',
                'Impact_Sms',
                'MTX_ALARM_ISSUES_DETAILS',
                'Issue_Content',
                'RCA',
                'MTX_SPECIFIC_PROBLEM',
                'SPAN_CIRCLE_OWNER',
                'MTX_HPSM_TT_CREATION_DATE',
                'IS_BUNCH_TT',
                'MTX_NSSID as NSSID',
                'MTX_SITE_NAME as Site_Name',
                'ClosedTime',

                DB::raw("CONCAT(
                    LPAD(FLOOR(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_ALARM_END_DATE) / 3600), 2, '0'), 'h ',
                    LPAD(FLOOR(MOD(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_ALARM_END_DATE) / 60, 60)), 2, '0'), 'm'
                ) as dt_mttr"),

                DB::raw("CONCAT(
                    LPAD(FLOOR(TIMESTAMPDIFF(SECOND, CREATED_AT, ClosedTime) / 3600), 2, '0'), 'h ',
                    LPAD(FLOOR(MOD(TIMESTAMPDIFF(SECOND, CREATED_AT, ClosedTime) / 60, 60)), 2, '0'), 'm'
                ) as sd_mttr"),

                DB::raw("CONCAT(
                    LPAD(FLOOR(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_HPSM_TT_CREATION_DATE) / 3600), 2, '0'), 'h ',
                    LPAD(FLOOR(MOD(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_HPSM_TT_CREATION_DATE) / 60, 60)), 2, '0'), 'm'
                ) as hpsm_tt_mttr"),
            ];

            $openedTTData = MTX_Alarm::select($selectColumns)
                ->where('CURRENT_STATUS', 'OPEN')
                ->with([
                    'callHistory:call_history_id,HPSM_TT,just_spoke_reason,just_spoke_level,caller_number,caller_name,cr_number,call_duration,user_id',
                    'childAlarms:id,ALARM_ID,PARENT_ID',
                    'escalationMatrix:NSS_ID,site_type,Site_Name'
                ])
                ->orderBy('MTX_HPSM_TT_CREATION_DATE', 'desc');

            // Filters 
            if (!empty($domain)) {
                $domainArr = $this->explodeStringfromURL($domain);
                $openedTTData->whereIn('CATEGORY', $domainArr);
            }

            if (!empty($priority)) {
                $priorityArr = $this->explodeStringfromURL($priority);
                $openedTTData->whereIn('priority_by_p', $priorityArr);
            }

            if (!empty($circle)) {
                $circleArr = $this->explodeStringfromURL($circle);
                $openedTTData->whereIn('MTX_SPAN_CIR_NAME', $circleArr);
            }

            if ($start_date && $end_date) {
                $openedTTData->whereBetween('CREATED_AT', [
                    Carbon::parse($start_date)->startOfDay(),
                    Carbon::parse($end_date)->endOfDay()
                ]);
            }

            $openedTTData = $openedTTData->get();

            // ------------------ COUNTERS ------------------
            $counts = [
                '4hours' => 0,
                '8hours' => 0,
                '12hours' => 0,
                '24hours' => 0,
            ];

            $ttsByRange = [
                '4hours' => [],
                '8hours' => [],
                '12hours' => [],
                '24hours' => [],
            ];

            $currentTime = Carbon::now();

            $csvFileName = 'opened-tt-list_' . $cat . '_' . date('Y-m-d') . '.csv';

            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$csvFileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            return response()->stream(function () use ($openedTTData, $counts, $ttsByRange, $currentTime) {
                $output = fopen('php://output', 'w');

                // CSV HEADER
                fputcsv($output, [
                    'MTX_HPSM_TT',
                    'Ticket Type',
                    'Downtime_Start',
                    'HPSM Creation Time',
                    'Category',
                    'Subcategory',
                    'Subtype',
                    'Priority',
                    'Node_Name',
                    'Vendor',
                    'Circle',
                    'Zone',
                    'RCA_Name',
                    'RCA_SMS',
                    'Alarm_ID',
                    'Impact_SMS',
                    'Resolution',
                    'Issue Detail',
                    'Issue Content',
                    'Alarm Slogan',
                    'Just Spoke Reason',
                    'Just Spoke Level',
                    'Call ID',
                    'CR Number',
                    'Caller Name',
                    'Caller Number',
                    'Call Duration',
                    'Login User',
                    'CREATED_AT',
                    'UPDATED_AT',
                    'NSSID',
                    'Site Type',
                    'Site Name',
                    'ClosedTime',
                    'DT MTTR',
                    'SD MTTR',
                    'HPSMTT MTTR',
                    'Aging Time'
                ]);

                foreach ($openedTTData as $tt) {

                    // --------- AGING LOGIC & COUNTERS ----------
                    $creationDate = Carbon::parse($tt->MTX_HPSM_TT_CREATION_DATE);
                    $hoursDiff = $currentTime->diffInHours($creationDate);
                    if ($hoursDiff == 0) $hoursDiff = 1;

                    if ($hoursDiff <= 4) {
                        $counts['4hours']++;
                        $ttsByRange['4hours'][] = $tt;
                    } elseif ($hoursDiff <= 8) {
                        $counts['8hours']++;
                        $ttsByRange['8hours'][] = $tt;
                    } elseif ($hoursDiff <= 12) {
                        $counts['12hours']++;
                        $ttsByRange['12hours'][] = $tt;
                    } elseif ($hoursDiff <= 24) {
                        $counts['24hours']++;
                        $ttsByRange['24hours'][] = $tt;
                    }

                    $agingString = $hoursDiff . " hrs";

                    // --------- CALL + USER DETAILS ----------
                    $firstCall = $tt->callHistory[0] ?? null;
                    $userId = $firstCall['user_id'] ?? null;
                    $userName = DB::table('user_master')
                        ->where('USER_ID', $userId)
                        ->value('FULL_NAME') ?? '';

                    $ticketType = $tt->IS_BUNCH_TT == 'NO' ? 'Parent' : 'Child';

                    // --------- WRITE CSV ROW ----------
                    fputcsv($output, [
                        $tt->MTX_HPSM_TT,
                        $ticketType,
                        $tt->MTX_ALARM_START_DATE,
                        $tt->MTX_HPSM_TT_CREATION_DATE,
                        $tt->CATEGORY,
                        $tt->Sub_Category,
                        $tt->subtype,
                        $tt->MTX_PRIORITY,
                        $tt->MTX_NODE_NAME,
                        $tt->MTX_VENDOR,
                        $tt->MTX_SPAN_CIR_NAME,
                        $tt->MTX_ZONE,
                        $tt->rca_name,
                        $tt->RCA,
                        $tt->MTX_ALARM_ID,
                        $tt->Impact_Sms,
                        $tt->Resolution,
                        $tt->MTX_ALARM_ISSUES_DETAILS,
                        $tt->Issue_Content,
                        $tt->MTX_SPECIFIC_PROBLEM,
                        $firstCall['just_spoke_reason'] ?? '',
                        $firstCall['just_spoke_level'] ?? '',
                        $firstCall['call_id'] ?? '',
                        $firstCall['cr_number'] ?? '',
                        $firstCall['caller_name'] ?? '',
                        $firstCall['caller_number'] ?? '',
                        $firstCall['call_duration'] ?? '',
                        $userName,
                        $tt->CREATED_AT,
                        $tt->UPDATED_AT,
                        $tt->MTX_NSSID ?? '',
                        $tt->escalationMatrix->site_type ?? '',
                        $tt->escalationMatrix->Site_Name ?? '',
                        $tt->ClosedTime ?? '',
                        $tt->dt_mttr ?? '',
                        $tt->sd_mttr ?? '',
                        $tt->hpsm_tt_mttr ?? '',
                        $agingString
                    ]);
                }

                fclose($output);
            }, 200, $headers);
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }


    public function getFileAndUpdateDB()
    {
        try {
            $filePath = '/archive/BssInfraEM/PP_BSS_SITE_FILTERS.csv';
            if (!file_exists($filePath)) {
                return response()->json(['success' => false, 'message' => "File not found: {$filePath}"], 404);
            }

            $file = fopen($filePath, 'r');
            if (!$file) return response()->json(['success' => false, 'message' => 'Unable to open file'], 400);

            // Detect delimiter
            $firstLine = fgets($file);
            rewind($file);
            $delimiter = (strpos($firstLine, "\t") !== false) ? "\t" : ",";

            // Read raw headers and normalize them to safer keys (uppercase, underscores)
            $rawHeaders = fgetcsv($file, 0, $delimiter);
            $headers = [];
            if (is_array($rawHeaders)) {
                foreach ($rawHeaders as $h) {
                    $clean = strtoupper(trim($h));
                    // replace common separators with underscore then remove non-alnum/_
                    $clean = preg_replace('/[\s\-\/\.\#\(\)]+/', '_', $clean);
                    $clean = preg_replace('/[^A-Z0-9_]/', '', $clean);
                    $headers[] = $clean;
                }
            }

            \Log::info('Detected Delimiter', ['delimiter' => $delimiter]);
            \Log::info('CSV Raw Headers', $rawHeaders);
            \Log::info('CSV Clean Headers', $headers);

            $batch = [];
            $batchSize = 500;
            $rowCount = $successCount = $errorCount = 0;

            while (($row = fgetcsv($file, 0, $delimiter)) !== false) {
                $rowCount++;
                if (count($row) < 3) continue;

                $normalized = [];
                foreach ($headers as $i => $h) {
                    $normalized[$h] = trim($row[$i] ?? '');
                }

                // Robust lookup for circle (accept multiple possible header names)
                $circle = trim(
                    $normalized['CIRCLE'] ??
                        $normalized['OWNER_CIRCLE'] ??
                        $normalized['OWNERCIRCLE'] ??
                        $normalized['SPAN_CIRCLE_OWNER'] ??
                        $normalized['MTX_SPAN_CIR_NAME'] ??
                        $normalized['OWNER'] ??
                        ''
                );

                $vendor = trim($normalized['BOO_VENDOR'] ?? '');
                $nssId  = trim($normalized['NSS_ID'] ?? '');
                $city   = trim($normalized['CITY'] ?? ($normalized['CITY_NAME'] ?? ''));
                $ipId   = trim($normalized['IP_ID'] ?? '');
                $node_name   = trim($normalized['NODE_NAME'] ?? '');
                $siteName   = trim($normalized['SITENAME'] ?? '');

                if (!$circle || !$vendor || !$nssId) {
                    $errorCount++;
                    continue;
                }

                $strategic = strtoupper(trim($normalized['STRATEGIC_SITES'] ?? ''));
                $ishub     = strtoupper(trim($normalized['ISHUB'] ?? ''));

                // Default
                $site_type = $normalized['SITE_TYPE'] ?? '';

                if ($strategic === 'YES' && $ishub !== 'YES') {
                    $site_type = 'STRATEGIC';
                } elseif ($strategic !== 'YES' && $ishub === 'YES') {
                    $site_type = 'HUB';
                } elseif ($strategic === 'YES' && $ishub === 'YES') {
                    $site_type = 'HUB';
                }

                // 🔹 CSV → DB Mapping (UPDATED)
                $batch[] = [
                    'NSS_ID' => strtoupper($nssId),
                    'Owner_Circle' => $circle,
                    'IP_VENDOR' => $vendor,

                    'OSS_Node_ID' => $normalized['NODE_ID'] ?? '',

                    'ZONE' => $normalized['ZONE'] ?? '',
                    'PERSON1' => $normalized['ENGINEER_NAME'] ?? '',
                    'MOB1' => $normalized['ENGINEER_MOBILE'] ?? '',
                    'EMAIL1' => $normalized['ENGINEER_EMAIL'] ?? '',  // ✅ NEW

                    'latitude' => $normalized['LATITUDE'] ?? '',
                    'SITE_TYPE' => $site_type,
                    'longitude' => $normalized['LONGITUDE'] ?? '',
                    'SUB_ZONE' => $normalized['SUB_ZONE'] ?? '',

                    'PERSON2' => $normalized['CLUSTER_INCHARGE'] ?? '',
                    'MOB2' => $normalized['CLUSTER_INCHARGE_NO'] ?? '',
                    'EMAIL2' => $normalized['CLUSTER_INCHARGE_EMAIL'] ?? '',  // ✅ NEW

                    'PERSON4' => $normalized['CLUSTER_MANAGER'] ?? '',
                    'MOB4' => $normalized['CLUSTER_MANAGER_NO'] ?? '',
                    'EMAIL4' => $normalized['CLUSTER_MANAGER_EMAIL'] ?? '',  // ✅ NEW
                    'city' => $city,
                    'MTX_VTH_ID' => $ipId,
                    'Node_Name' => $node_name,
                    'Site_Name' => $siteName,
                    'Category' => 'BSS',

                ];

                if (count($batch) >= $batchSize) {
                    $this->updateBatch($batch, $successCount, $errorCount);
                    $batch = [];
                }
            }

            if (!empty($batch)) {
                $this->updateBatch($batch, $successCount, $errorCount);
            }

            fclose($file);



            return response()->json([
                'success' => true,
                'message' => 'CSV processed successfully',
                'summary' => compact('rowCount', 'successCount', 'errorCount')
            ]);
        } catch (\Throwable $th) {
            \Log::error("Error in getFileAndUpdateDB: {$th->getMessage()} at line {$th->getLine()}");
            return response()->json(['success' => false, 'message' => $th->getMessage()], 500);
        }
    }


    private function updateBatch($batch, &$successCount, &$errorCount)
    {
        $chunkNumber = 0;

        foreach (array_chunk($batch, 1000) as $chunk) {

            $chunkNumber++;
            $cleanedChunk = [];
            $uniqueCheck  = [];

            foreach ($chunk as $row) {

                $cleanId = strtoupper(preg_replace('/\s+/', '', trim($row['NSS_ID'])));
                if (!$cleanId) continue;

                if (!isset($uniqueCheck[$cleanId])) {

                    $uniqueCheck[$cleanId] = true;
                    $row['NSS_ID'] = $cleanId;

                    $category = trim($row['Category'] ?? '');
                    $row['Category'] = $category !== '' ? $category : 'BSS';

                    // Sirf BSS rows process hongi
                    if ($row['Category'] === 'BSS') {
                        $cleanedChunk[] = $row;
                    }
                }
            }

            if (empty($cleanedChunk)) continue;

            $allCsvIds = array_column($cleanedChunk, 'NSS_ID');

            $existingIds = DB::table('tbl_esclation_matrix_cxx')
                ->whereIn(DB::raw("REPLACE(TRIM(UPPER(NSS_ID)), ' ', '')"), $allCsvIds)
                ->pluck('NSS_ID')
                ->map(fn($id) => strtoupper(preg_replace('/\s+/', '', trim($id))))
                ->toArray();

            $existingIds = array_flip($existingIds);

            $insertRows = [];
            $updateRows = [];

            foreach ($cleanedChunk as $row) {

                if (isset($existingIds[$row['NSS_ID']])) {
                    $updateRows[] = $row;
                } else {
                    $insertRows[$row['NSS_ID']] = $row;
                }
            }

            /*
        |--------------------------------
        | INSERT NEW ROWS
        |--------------------------------
        */

            if (!empty($insertRows)) {

                try {

                    DB::table('tbl_esclation_matrix_cxx')->insert(array_values($insertRows));
                    $successCount += count($insertRows);

                    \Log::info("Chunk {$chunkNumber}: Inserted " . count($insertRows));
                } catch (\Throwable $th) {

                    $errorCount += count($insertRows);
                    \Log::error("Insert failed chunk {$chunkNumber}: " . $th->getMessage());
                }
            }

            /*
        |--------------------------------
        | UPDATE EXISTING ROWS
        |--------------------------------
        */

            if (!empty($updateRows)) {

                foreach ($updateRows as $row) {

                    DB::table('tbl_esclation_matrix_cxx')
                        ->where(DB::raw("REPLACE(TRIM(UPPER(NSS_ID)), ' ', '')"), $row['NSS_ID'])
                        ->update($row);
                }

                $successCount += count($updateRows);

                \Log::info("Chunk {$chunkNumber}: Updated " . count($updateRows));
            }
        }


        \Log::info("✔ Batch Completed: Success={$successCount}, Errors={$errorCount}");
    }

    //circle infra lead mapping for person3

    public function circleInfraLead()
    {

        // $rows = DB::table('tbl_esclation_matrix_cxx')
        //     ->where('Category', 'BSS')
        //     ->where(function ($q) {
        //         $q->whereNull('PERSON3')
        //             ->orWhere('PERSON3', '');
        //     })
        //     ->select('NSS_ID', 'Owner_Circle')
        //     ->get();

        $rows = DB::table('tbl_esclation_matrix_cxx')
            ->where('Category', 'BSS')
            ->select('NSS_ID', 'Owner_Circle')
            ->get();

        foreach ($rows as $row) {

            $infra = DB::table('tbl_escalation_matrix_circle_infra_lead')
                ->where('CIRCLE', $row->Owner_Circle)
                ->first();

            if ($infra) {

                DB::table('tbl_esclation_matrix_cxx')
                    ->where('NSS_ID', $row->NSS_ID)
                    ->update([
                        'PERSON3' => $infra->PERSON3 ?? null,
                        'MOB3'    => $infra->MOB3 ?? null,
                        'EMAIL3'  => $infra->EMAIL3 ?? null,
                    ]);
            }
        }

        \Log::info("Circle Infra Lead update completed.");
    }

    //zone circle mapping for person5 to person12
    public function zoneCircleMapping()
    {
        $rows = DB::table('tbl_esclation_matrix_cxx')
            ->where('Category', 'BSS')
            ->select('NSS_ID', 'Owner_Circle', 'ZONE')
            ->get();

        foreach ($rows as $row) {

            $zone = DB::table('tbl_esclation_matrix_zone')
                ->where('CIRCLE', $row->Owner_Circle)
                ->where('ZONE', $row->ZONE)
                ->first();

            if ($zone) {

                DB::table('tbl_esclation_matrix_cxx')
                    ->where('NSS_ID', $row->NSS_ID)
                    ->update([

                        'PERSON5' => $zone->PERSON5 ?? null,
                        'MOB5' => $zone->MOB5 ?? null,
                        'EMAIL5' => $zone->EMAIL5 ?? null,

                        'PERSON6' => $zone->PERSON6 ?? null,
                        'MOB6' => $zone->MOB6 ?? null,
                        'EMAIL6' => $zone->EMAIL6 ?? null,

                        'PERSON7' => $zone->PERSON7 ?? null,
                        'MOB7' => $zone->MOB7 ?? null,
                        'EMAIL7' => $zone->EMAIL7 ?? null,

                        'PERSON8' => $zone->PERSON8 ?? null,
                        'MOB8' => $zone->MOB8 ?? null,
                        'EMAIL8' => $zone->EMAIL8 ?? null,

                        'PERSON9' => $zone->PERSON9 ?? null,
                        'MOB9' => $zone->MOB9 ?? null,
                        'EMAIL9' => $zone->EMAIL9 ?? null,

                        'PERSON10' => $zone->PERSON10 ?? null,
                        'MOB10' => $zone->MOB10 ?? null,
                        'EMAIL10' => $zone->EMAIL10 ?? null,

                        'PERSON11' => $zone->PERSON11 ?? null,
                        'MOB11' => $zone->MOB11 ?? null,
                        'EMAIL11' => $zone->EMAIL11 ?? null,

                        'PERSON12' => $zone->PERSON12 ?? null,
                        'MOB12' => $zone->MOB12 ?? null,
                        'EMAIL12' => $zone->EMAIL12 ?? null,
                    ]);
            }
        }

        \Log::info("Zone escalation update completed.");
    }


    // public function syncBSSNSSIDWithEscalationMatrix()
    // {
    //     try {
    //         $filePath = '/archive/BssInfraEM/PP_BSS_SITE_FILTERS.csv';

    //         if (!file_exists($filePath)) {
    //             return ['status' => 'error', 'message' => "CSV file not found at: {$filePath}"];
    //         }

    //         $handle = fopen($filePath, 'r');
    //         if (!$handle) {
    //             return ['status' => 'error', 'message' => "Unable to open CSV file"];
    //         }

    //         // Read header
    //         $header = fgetcsv($handle);
    //         $nssIdIndex = array_search('NSS_ID', $header);
    //         $nodeStatusIndex = array_search('NODE_STATUS', $header);
    //         $ishubIndex = array_search('ISHUB', $header);
    //         $strategicIndex = array_search('STRATEGIC_SITES', $header);

    //         if ($nssIdIndex === false || $nodeStatusIndex === false || $ishubIndex === false || $strategicIndex === false) {
    //             fclose($handle);
    //             return ['status' => 'error', 'message' => "Required column missing in CSV"];
    //         }

    //         $csvNSSIDs = [];
    //         $deleteNSSIDs = [];

    //         // Read CSV rows
    //         while (($row = fgetcsv($handle)) !== false) {
    //             $nss = trim($row[$nssIdIndex] ?? '');
    //             $nodeStatus = strtoupper(trim($row[$nodeStatusIndex] ?? ''));
    //             $ishub = strtoupper(trim($row[$ishubIndex] ?? ''));
    //             $strategic = strtoupper(trim($row[$strategicIndex] ?? ''));

    //             if (!empty($nss)) {
    //                 $csvNSSIDs[] = $nss;

    //                 // Extra deletion logic
    //                 if ($nodeStatus === 'LIVE' && $ishub === 'NO' && $strategic === 'NO') {
    //                     $deleteNSSIDs[] = $nss;
    //                 }
    //             }
    //         }
    //         fclose($handle);

    //         // Existing DB NSS_IDs
    //         $dbNSSIDs = DB::table('tbl_esclation_matrix_cxx')
    //             ->where('Category', 'BSS')
    //             ->pluck('NSS_ID')
    //             ->toArray();

    //         // CSV mismatch deletion
    //         $idsToDelete = array_merge(
    //             array_diff($dbNSSIDs, $csvNSSIDs), // existing logic
    //             $deleteNSSIDs                       // extra logic based on NODE_STATUS, ISHUB, STRATEGIC_SITES
    //         );

    //         $idsToDelete = array_unique($idsToDelete);

    //         if (!empty($idsToDelete)) {
    //             $deleted = DB::table('tbl_esclation_matrix_cxx')
    //                 ->where('Category', 'BSS')
    //                 ->whereIn('NSS_ID', $idsToDelete)
    //                 ->delete();
    //         } else {
    //             $deleted = 0;
    //         }

    //         \Log::info('BSS NSS_ID Sync Complete', [
    //             'deleted_count' => $deleted,
    //             'deleted_nssids' => $idsToDelete,
    //             'timestamp' => now()
    //         ]);

    //         return [
    //             'status' => 'success',
    //             'message' => "{$deleted} NSS_ID removed based on CSV + Extra logic",
    //             'deleted_count' => $deleted,
    //             'removed_nssids' => $idsToDelete,
    //             'total_csv_nssids' => count(array_unique($csvNSSIDs)),
    //             'total_db_nssids' => count($dbNSSIDs)
    //         ];
    //     } catch (\Exception $e) {
    //         \Log::error("Sync Error: " . $e->getMessage());
    //         return ['status' => 'error', 'message' => $e->getMessage()];
    //     }
    // }





    public function getBSSAlarmHourlyFlowSummary(Request $request)
    {
        try {
            $startDate = $request->input('start_date');
            $endDate   = $request->input('end_date');
            $domain = $request->input('domain') ?? $request->input('Domain');

            $restoreMinutes = $request->input('restore_minutes');
            $circle    = $request->input('circle');
            $alarm    = $request->input('alarm');
            $siteType  = $request->input('site_type');

            // RCA Types
            $rcaTypes = [
                'RCA: AC_FAIL',
                'RCA: DG_FAIL_TO_START',
                'RCA: FIRE_AND_SMOKE',
                'RCA: HIGH_ROOM_TEMPERATURE',
                'RCA: LOW_BATTERY',
                'RCA: RECTIFIER_FAIL',
                'PAC fail (Common Alarm)',
                'HIGH_ROOM_TEMPERATURE',
                'PAC Input fail',
                'DG Fail To Start',
                'UPS Rectifier Module Fail / UPS Inverter Fail',
                'Battery Voltage Low / LOW DC'
            ];

            // RCA Types to exclude for HUB
            $hubExcludeRCAs = [
                'RCA: AC_FAIL',
                'RCA: RECTIFIER_FAIL',
                'RCA: DG_FAIL_TO_START'
            ];

            // ==============================
            // Hourly Query
            // ==============================
            $query = MTX_Alarm::select(
                'mtx_tbl_nds_alarm.rca_name',
                DB::raw('HOUR(mtx_tbl_nds_alarm.CREATED_AT) as alarm_hour'),
                DB::raw('COUNT(DISTINCT mtx_tbl_nds_alarm.id) as alarm_count')
            )
                ->whereIn('mtx_tbl_nds_alarm.CURRENT_STATUS', ['OPEN', 'CLOSE'])
                ->whereNotNull('mtx_tbl_nds_alarm.MTX_HPSM_TT')
                ->where(function ($q) {
                    $q->where('mtx_tbl_nds_alarm.IS_BUNCH_TT', 'NO')
                        ->orWhereNull('mtx_tbl_nds_alarm.IS_BUNCH_TT');
                });

            if ($startDate && $endDate) {
                $query->whereBetween(DB::raw('DATE(mtx_tbl_nds_alarm.CREATED_AT)'), [$startDate, $endDate]);
            }

            if (!empty($domain)) {
                $query->where('mtx_tbl_nds_alarm.CATEGORY', $domain);
            } else {
                $query->whereIn('mtx_tbl_nds_alarm.CATEGORY', ['NSS', 'BSS']);
            }

            if (!empty($circle)) {
                $circles = is_array($circle) ? $circle : explode(',', $circle);
                $query->whereIn('mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME', $circles);
            }

            if (!empty($alarm)) {
                $alarms = is_array($alarm) ? $alarm : explode(',', $alarm);
                $query->whereIn('mtx_tbl_nds_alarm.rca_name', $alarms);
            }

            // SITE TYPE FILTER
            if (!empty($siteType)) {
                $types = is_array($siteType) ? $siteType : explode(',', $siteType);

                $query->leftJoin('tbl_esclation_matrix as em', 'mtx_tbl_nds_alarm.MTX_NSSID', '=', 'em.NSS_ID');

                $query->where(function ($q) use ($types) {
                    foreach ($types as $type) {
                        $q->orWhere(DB::raw('LOWER(em.SITE_TYPE)'), 'LIKE', '%' . strtolower($type) . '%');
                    }
                });


                // 🚫 Exclude Specific RCA Types for HUB
                $typesLower = array_map('strtolower', $types);
                $query->whereRaw("
    NOT (
        UPPER(em.site_type) = 'HUB'
        AND mtx_tbl_nds_alarm.rca_name IN ('RCA: AC_FAIL', 'RCA: DG_FAIL_TO_START', 'RCA: RECTIFIER_FAIL')
    )
");
            }

            if (!empty($restoreMinutes)) {
                $query->whereRaw("
                    TIMESTAMPDIFF(
                        MINUTE,
                        CONCAT(mtx_tbl_nds_alarm.MTX_ALARM_START_DATE,' ',mtx_tbl_nds_alarm.MTX_ALARM_START_TIME),
                        CONCAT(mtx_tbl_nds_alarm.MTX_ALARM_END_DATE,' ',mtx_tbl_nds_alarm.MTX_ALARM_END_TIME)
                    ) <= ?
                ", [$restoreMinutes]);
            }

            $query->groupBy('mtx_tbl_nds_alarm.rca_name', DB::raw('HOUR(mtx_tbl_nds_alarm.CREATED_AT)'));
            $results = $query->get();







            // ==============================
            // Minute-wise Query
            // ==============================
            $minuteQuery = MTX_Alarm::select(
                DB::raw('HOUR(mtx_tbl_nds_alarm.CREATED_AT) + 1 as alarm_hour'),
                DB::raw('
                    CASE
                        WHEN TIMESTAMPDIFF(
                            MINUTE,
                            CONCAT(mtx_tbl_nds_alarm.MTX_ALARM_START_DATE," ",mtx_tbl_nds_alarm.MTX_ALARM_START_TIME),
                            CONCAT(mtx_tbl_nds_alarm.MTX_ALARM_END_DATE," ",mtx_tbl_nds_alarm.MTX_ALARM_END_TIME)
                        ) < 1 THEN 1
                        WHEN TIMESTAMPDIFF(
                            MINUTE,
                            CONCAT(mtx_tbl_nds_alarm.MTX_ALARM_START_DATE," ",mtx_tbl_nds_alarm.MTX_ALARM_START_TIME),
                            CONCAT(mtx_tbl_nds_alarm.MTX_ALARM_END_DATE," ",mtx_tbl_nds_alarm.MTX_ALARM_END_TIME)
                        ) > 60 THEN 60
                        ELSE TIMESTAMPDIFF(
                            MINUTE,
                            CONCAT(mtx_tbl_nds_alarm.MTX_ALARM_START_DATE," ",mtx_tbl_nds_alarm.MTX_ALARM_START_TIME),
                            CONCAT(mtx_tbl_nds_alarm.MTX_ALARM_END_DATE," ",mtx_tbl_nds_alarm.MTX_ALARM_END_TIME)
                        )
                    END as restore_minute
                '),
                DB::raw('COUNT(DISTINCT mtx_tbl_nds_alarm.id) as alarm_count')
            )
                //->whereIn('mtx_tbl_nds_alarm.rca_name', $rcaTypes)
                ->whereIn('mtx_tbl_nds_alarm.CURRENT_STATUS', ['OPEN', 'CLOSE'])
                ->whereNotNull('mtx_tbl_nds_alarm.MTX_HPSM_TT')
                ->where(function ($q) {
                    $q->where('mtx_tbl_nds_alarm.IS_BUNCH_TT', 'NO')
                        ->orWhereNull('mtx_tbl_nds_alarm.IS_BUNCH_TT');
                });

            if ($startDate && $endDate) {
                $minuteQuery->whereBetween(DB::raw('DATE(mtx_tbl_nds_alarm.CREATED_AT)'), [$startDate, $endDate]);
            }

            if (!empty($domain)) {
                $minuteQuery->where('mtx_tbl_nds_alarm.CATEGORY', $domain);
            } else {
                $minuteQuery->whereIn('mtx_tbl_nds_alarm.CATEGORY', ['NSS', 'BSS']);
            }

            if (!empty($circle)) {
                $circles = is_array($circle) ? $circle : explode(',', $circle);
                $minuteQuery->whereIn('mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME', $circles);
            }

            if (!empty($alarm)) {
                $alarms = is_array($alarm) ? $alarm : explode(',', $alarm);
                $minuteQuery->whereIn('mtx_tbl_nds_alarm.rca_name', $alarms);
            }

            // SITE TYPE FILTER
            if (!empty($siteType)) {
                $types = is_array($siteType) ? $siteType : explode(',', $siteType);

                $minuteQuery->leftJoin(
                    'tbl_esclation_matrix as em',
                    'mtx_tbl_nds_alarm.MTX_NSSID',
                    '=',
                    'em.NSS_ID'
                );

                $minuteQuery->where(function ($q) use ($types) {
                    foreach ($types as $type) {
                        $q->orWhere(DB::raw('LOWER(em.SITE_TYPE)'), 'LIKE', '%' . strtolower($type) . '%');
                    }
                });

                // 🚫 Exclude RCA Types for HUB
                $typesLower = array_map('strtolower', $types);
                $query->whereRaw("
    NOT (
        UPPER(em.site_type) = 'HUB'
        AND mtx_tbl_nds_alarm.rca_name IN ('RCA: AC_FAIL', 'RCA: DG_FAIL_TO_START', 'RCA: RECTIFIER_FAIL')
    )
");
            }



            if (!empty($restoreMinutes)) {
                $minuteQuery->whereRaw("
                    TIMESTAMPDIFF(
                        MINUTE,
                        CONCAT(mtx_tbl_nds_alarm.MTX_ALARM_START_DATE,' ',mtx_tbl_nds_alarm.MTX_ALARM_START_TIME),
                        CONCAT(mtx_tbl_nds_alarm.MTX_ALARM_END_DATE,' ',mtx_tbl_nds_alarm.MTX_ALARM_END_TIME)
                    ) <= ?
                ", [$restoreMinutes]);
            }

            $minuteQuery->groupBy('alarm_hour', 'restore_minute');
            $minuteResults = $minuteQuery->get();

            // Initialize 24x60 matrix
            $minuteData = [];
            for ($h = 1; $h <= 24; $h++) {
                $minuteData[$h] = array_fill(1, 60, 0);
            }

            // Fill minute data
            foreach ($minuteResults as $row) {
                $h = (int)$row->alarm_hour;
                $restoreMinute = max(1, min(60, (int)$row->restore_minute));
                $minuteData[$h][$restoreMinute] += (int)$row->alarm_count;
            }

            // Build minute table
            $minuteTableData = [];
            for ($h = 1; $h <= 24; $h++) {
                $row = ['Hour' => $h];
                $rowTotal = 0;
                for ($m = 1; $m <= 60; $m++) {
                    $row[$m . ' min'] = $minuteData[$h][$m];
                    $rowTotal += $minuteData[$h][$m];
                }
                $row['Grand Total'] = $rowTotal;
                $minuteTableData[] = $row;
            }

            // ==============================
            // Build Hourly Table
            // ==============================
            $hourColumns = [];
            for ($i = 1; $i <= 24; $i++) $hourColumns[$i] = $i . "hrs";

            $hourlyData = [];
            $grandTotals = [];
            foreach ($rcaTypes as $rca) $hourlyData[$rca] = array_fill(1, 24, 0);
            $grandTotals = array_fill(1, 24, 0);

            foreach ($results as $res) {
                $rca = $res->rca_name;
                $hour = (int)$res->alarm_hour + 1;
                if ($hour >= 1 && $hour <= 24) {
                    $hourlyData[$rca][$hour] = (int)$res->alarm_count;
                    $grandTotals[$hour] += (int)$res->alarm_count;
                }
            }

            $tableData = [];
            $grandTotalAll = 0;

            foreach ($rcaTypes as $rca) {
                $row = ['Row Labels' => $rca];
                $rowTotal = 0;
                foreach ($hourColumns as $key => $label) {
                    $row[$label] = $hourlyData[$rca][$key] ?? 0;
                    $rowTotal += $row[$label];
                }
                $row['Grand Total'] = $rowTotal;
                $grandTotalAll += $rowTotal;
                $tableData[] = $row;
            }

            $grandTotalRow = ['Row Labels' => 'Grand Total'];
            foreach ($hourColumns as $key => $label) $grandTotalRow[$label] = $grandTotals[$key] ?? 0;
            $grandTotalRow['Grand Total'] = $grandTotalAll;
            $tableData[] = $grandTotalRow;

            // Minute columns
            $minuteColumns = [];
            for ($i = 1; $i <= 60; $i++) $minuteColumns[] = $i . ' min';

            // ==============================
            // Return Response
            // ==============================
            return response()->json([
                'status' => true,
                'message' => 'Success',
                'data' => [
                    'tableData' => $tableData,
                    'hourColumns' => $hourColumns,
                    'minuteTableData' => $minuteTableData,
                    'minuteColumns' => $minuteColumns,
                    'filters' => [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                        'Domain' => $domain,
                        'circle' => $circle,
                        'circle_list' => CircleMaster::where('status', 1)->pluck('name')->toArray(),
                        'alarm' => $alarm,
                        'alarm_list' => $rcaTypes,
                        'site_type' => $siteType,
                        'site_type_list' => DB::table('tbl_esclation_matrix')->where('SITE_TYPE', '!=', '')->where('SITE_TYPE', '!=', 'MTX-HUB')->distinct()->pluck('SITE_TYPE')->toArray(),
                        'restore_minutes' => $restoreMinutes
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }



    // public function importFromUrl()
    // {

    //     $filePath = public_path('csvAttech/tbl_esclation_matrix_cloud.csv');

    //     if (!file_exists($filePath)) {
    //         return "CSV file not found: " . $filePath;
    //     }

    //     if (($handle = fopen($filePath, "r")) === FALSE) {
    //         return "Unable to open file!";
    //     }

    //     $header = fgetcsv($handle);

    //     $cleanHeader = [];
    //     foreach ($header as $col) {
    //         $col = trim($col);
    //         $col = strtolower($col);
    //         $col = str_replace([' ', '-', '/', '.', '(', ')'], '_', $col);
    //         $col = preg_replace('/[^a-z0-9_]/', '', $col);
    //         $cleanHeader[] = $col;
    //     }

    //     while (($row = fgetcsv($handle)) !== FALSE) {

    //         if (count($row) < 2) continue;

    //         if (count($row) !== count($cleanHeader)) {
    //             $row = array_pad($row, count($cleanHeader), null);
    //             $row = array_slice($row, 0, count($cleanHeader));
    //         }

    //         $data = array_combine($cleanHeader, $row);

    //         foreach ($data as $k => $v) {
    //             $data[$k] = $v === "" ? null : trim($v);
    //         }
    //         $data['person11'] = $data['person11'] ?? '';
    //         $data['mob11']    = $data['mob11'] ?? '';
    //         $data['email11']  = $data['email11'] ?? '';

    //         try {

    //             // ✅ IMPORTANT: esc_id hata diya — taaki new row bane
    //             unset($data['esc_id']);

    //             // ✅ Hamesha niche NEW INSERT hoga
    //             DB::table('tbl_esclation_matrix_cloud_copy')->insert($data);
    //         } catch (\Exception $e) {
    //             dd([
    //                 'error' => $e->getMessage(),
    //                 'row'   => $data,
    //                 'raw'   => $row,
    //                 'header' => $cleanHeader
    //             ]);
    //         }
    //     }

    //     fclose($handle);

    //     return "CSV imported successfully! Same esc_id bhi new row ke roop me insert hoga ✅";
    // }


    public function importFromUrl()
    {
        $filePath = public_path('csvAttech/tbl_esclation_matrix.csv');

        if (!file_exists($filePath)) {
            return "CSV file not found: " . $filePath;
        }

        if (($handle = fopen($filePath, "r")) === false) {
            return "Unable to open CSV file!";
        }

        // Header read
        $header = fgetcsv($handle);

        // Header normalize (DB column match ke liye)
        $cleanHeader = [];
        foreach ($header as $col) {
            $col = trim($col);
            $col = strtolower($col);
            $col = str_replace([' ', '-', '/', '.', '(', ')'], '_', $col);
            $col = preg_replace('/[^a-z0-9_]/', '', $col);
            $cleanHeader[] = $col;
        }

        while (($row = fgetcsv($handle)) !== false) {

            if (count($row) < 2) continue;

            if (count($row) !== count($cleanHeader)) {
                $row = array_pad($row, count($cleanHeader), null);
                $row = array_slice($row, 0, count($cleanHeader));
            }

            $data = array_combine($cleanHeader, $row);

            foreach ($data as $k => $v) {
                $data[$k] = $v === "" ? null : trim($v);
            }

            // Optional columns safety
            $data['person11'] = $data['person11'] ?? null;
            $data['mob11']    = $data['mob11'] ?? null;
            $data['email11']  = $data['email11'] ?? null;

            try {
                // esc_id hata diya taaki hamesha NEW row bane
                unset($data['esc_id']);

                DB::table('tbl_esclation_matrix20')->insert($data);
            } catch (\Exception $e) {
                dd([
                    'error'  => $e->getMessage(),
                    'row'    => $data,
                    'raw'    => $row,
                    'header' => $cleanHeader
                ]);
            }
        }

        fclose($handle);

        // ----- CSV imported into tbl_esclation_matrix20 -----
        // Now returning success for that import
        // You can call the zone-wise updater separately via the new method below
        // (see updateZoneEscalationFromCsv)

        // ----- End of previous CSV import method -----

        return "CSV imported successfully into tbl_esclation_matrix20 ✅";
    }


    /**
     * Step 1: Logic to generate the CSV file for yesterday's data
     */


    public function sendDailySlaMail(Request $request)
    {
        try {

            // ================================
            // 1️⃣ Generate CSV File
            // ================================
            $reportDateObj = Carbon::yesterday();
            // $csvFileName = 'SLA-report-list_' . date('Y-m-d') . '.csv';
            $csvFileName = 'SLA-report-list_' . $reportDateObj->format('Y-m-d') . '.csv';

            $csvDirectory = public_path('csvAttech');

            // Create directory if not exists
            if (!is_dir($csvDirectory)) {
                mkdir($csvDirectory, 0755, true);
            }

            $filePath = $csvDirectory . DIRECTORY_SEPARATOR . $csvFileName;

            // Open CSV
            $output = fopen($filePath, 'w');

            // CSV Header
            fputcsv($output, [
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
                'SD Start Time',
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
                'Login'

            ]);

            // CSV Header (write only once)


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
                'mtx_tbl_nds_alarm.IP_VENDOR',
                'mtx_tbl_nds_alarm.RCA',
                'mtx_tbl_nds_alarm.MTX_MTTR',
                'mtx_tbl_nds_alarm.ClosedTime',
                'tbl_esclation_matrix.SITE_TYPE',
                'tbl_esclation_matrix.Site_Name'
            )
                ->with([
                    'callHistory',
                    'callHistory.user'
                ])
                ->leftJoin('tbl_esclation_matrix', function ($join) {

                    $join->on('mtx_tbl_nds_alarm.MTX_NODE_NAME', '=', 'tbl_esclation_matrix.NODE_NAME')

                        ->orOn('mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
                        ->where('mtx_tbl_nds_alarm.CATEGORY', '=', 'BSS');
                })

                ->whereNotIn('mtx_tbl_nds_alarm.id', $alarmIds)

                ->where(function ($q) {
                    $q->where('mtx_tbl_nds_alarm.Domain', '=', 'BSS');
                })
                ->whereDate('mtx_tbl_nds_alarm.CREATED_AT', Carbon::yesterday())
                ->where(function ($q) {
                    $q->where('mtx_tbl_nds_alarm.CATEGORY', '!=', 'BSS')
                        ->orWhere(function ($sub) {
                            $sub->whereNotNull('mtx_tbl_nds_alarm.MTX_NSSID')
                                ->whereNotNull('tbl_esclation_matrix.SITE_TYPE')
                                ->where('tbl_esclation_matrix.SITE_TYPE', '!=', 'MTX');
                        });
                })
                ->where(function ($q) {
                    $blocked = [
                        'RCA: AC_FAIL',
                        'RCA: DG_FAIL_TO_START',
                        'RCA: RECTIFIER_FAIL'
                    ];

                    $q->where('tbl_esclation_matrix.SITE_TYPE', '!=', 'HUB')
                        ->orWhereNotIn('mtx_tbl_nds_alarm.RCA', $blocked);
                });



            $query->chunk(500, function ($alarms) use ($output) {

                foreach ($alarms as $value) {

                    // Total Attempt Call = All call records
                    $totalAttemptCall = $value->callHistory()->count();

                    // Total Answered Call = Duration > 0
                    $totalAnsweredCall = $value->callHistory()
                        ->whereNotNull('call_id')
                        ->whereNotNull('call_duration')
                        ->where('call_duration', '>', 0)
                        ->count();

                    $slaStatus = 'Out of SLA';

                    if ($totalAttemptCall > 0) {
                        $createdAt = Carbon::parse($value->alarm_created_at);

                        $validCalls = $value->callHistory
                            ->filter(function ($call) use ($createdAt) {
                                return $call->call_id &&
                                    $call->call_duration > 0 &&
                                    Carbon::parse($call->created_at)
                                    ->diffInMinutes($createdAt) <= 20;
                            })
                            ->pluck('person_level')
                            ->unique()
                            ->toArray();

                        if (count($validCalls) >= 5) {
                            $slaStatus = 'Within SLA';
                        }
                    }

                    $userName = '-';
                    $lastCallTime = '-';
                    $justSpokeLevel = '-';
                    $justSpokeReason = '-';

                    if ($value->callHistory->count() > 0) {
                        $firstCall = $value->callHistory->first();
                        $lastCall  = $value->callHistory->last();

                        $lastCallTime    = optional($lastCall)->created_at ?? '-';
                        $justSpokeLevel  = $firstCall->just_spoke_level ?? '-';
                        $justSpokeReason = $firstCall->just_spoke_reason ?? '-';

                        if ($firstCall->USER_ID && $firstCall->user) {
                            $userName = $firstCall->user->FULL_NAME ?? '-';
                        }
                    }

                    // PERSON1–11
                    $persons = array_fill(1, 12, '-');
                    foreach ($value->callHistory as $call) {
                        if (preg_match('/^L(\d{1,2})$/', $call->person_level, $m)) {
                            $level = (int) $m[1];
                            if ($level >= 1 && $level <= 11) {
                                $persons[$level] = 'Yes';
                            }
                        }
                    }

                    // DT End - DT Start
                    if ($value->MTX_ALARM_START_DATE && $value->MTX_ALARM_END_DATE) {
                        $start = Carbon::parse($value->MTX_ALARM_START_DATE);
                        $end   = Carbon::parse($value->MTX_ALARM_END_DATE);

                        $durationDT = $end->diffInMinutes($start);
                    } else {
                        $durationDT = '-';
                    }

                    if ($value->alarm_created_at && $value->ClosedTime && $value->ClosedTime != '0000-00-00 00:00:00') {
                        $start = Carbon::parse($value->alarm_created_at);
                        $end   = Carbon::parse($value->ClosedTime);

                        // ✅ ONLY total minutes (digits only)
                        $durationSD = $end->diffInMinutes($start);
                    } else {
                        $durationSD = '-';
                    }

                    // DT Start - HPSM TT Start
                    if ($value->MTX_ALARM_START_DATE && $value->MTX_HPSM_TT_CREATION_DATE) {
                        $start = Carbon::parse($value->MTX_HPSM_TT_CREATION_DATE);
                        $end   = Carbon::parse($value->MTX_ALARM_START_DATE);

                        $durationTT = $end->diffInMinutes($start);
                    } else {
                        $durationTT = '-';
                    }


                    // CC MTR calculation
                    if (
                        !empty($value->alarm_created_at)
                        && !empty($value->ClosedTime)
                        && $value->ClosedTime != '0000-00-00 00:00:00'
                    ) {

                        $ccCreateObj   = Carbon::parse($value->alarm_created_at);
                        $sdttCloserObj = Carbon::parse($value->ClosedTime);

                        $totalMinutes = $sdttCloserObj->diffInMinutes($ccCreateObj);

                        $hours   = intdiv($totalMinutes, 60);
                        $minutes = $totalMinutes % 60;

                        $MTR = sprintf("%02dh %02dm", $hours, $minutes);
                    } else {
                        $MTR = '-';
                    }




                    fputcsv($output, [
                        $value->CATEGORY,
                        $value->MTX_HPSM_TT,
                        $value->MTX_SPAN_CIR_NAME,
                        $value->MTX_NODE_NAME,
                        !empty($value->MTX_NSSID) ? $value->MTX_NSSID : '-',
                        $value->rca_name,
                        $value->SITE_TYPE ?? '-',
                        $value->Site_Name ?? '-',
                        $value->IP_VENDOR,
                        $value->RCA,
                        $value->MTX_ALARM_START_DATE,
                        $value->MTX_HPSM_TT_CREATION_DATE,
                        $value->alarm_created_at,
                        $value->MTX_ALARM_END_DATE,
                        $value->ClosedTime,
                        $durationSD,
                        $durationDT,
                        $durationTT,
                        $slaStatus,
                        $MTR,
                        $value->MTX_MTTR,
                        $totalAttemptCall,
                        $totalAnsweredCall,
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
                        $justSpokeLevel,
                        $justSpokeReason,
                        $lastCallTime,
                        $userName
                    ]);
                }
            });

            fclose($output);

            // Check file exists
            if (!file_exists($filePath)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'CSV file not generated'
                ], 500);
            }

            // ================================
            // 2️⃣ Prepare Email Content
            // ================================

            // $reportDate = Carbon::yesterday()->format('d M Y');
            $displayDate = $reportDateObj->format('d M Y');


            $final_mail = "
            Dear Team,<br><br>
           Please find attached the Daily SLA TT Detailed Report for $displayDate.<br><br>
            Regards,<br>
            CloudCatch System
        ";

            \Log::info("CSV Path: " . $filePath);
            \Log::info("File Exists: " . (file_exists($filePath) ? "YES" : "NO"));


            // ================================
            // 3️⃣ Send Email with Attachment
            // ================================

            CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                "manish.m1@vodafoneidea.com,
                omkargovind.biradar48@vodafoneidea.com,
                dhirendra.pratap1@vodafoneidea.com,
                mahadev.shahane2@vodafoneidea.com,
                pratyush.srivastava@vodafoneidea.com,
                mtx.smartdesk@vodafoneidea.com",
                "ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co",
                "Daily SLA TT Detailed Report - $displayDate",
                $final_mail,
                $csvFileName   // ✅ Only file name
            );


            return response()->json([
                'status' => 'success',
                'message' => 'Email sent successfully'
            ]);
        } catch (\Exception $e) {

            \Log::error('Daily SLA Mail Error: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }







    function clearOldFiles()
    {

        $now = Carbon::now();

        // 🔴 Paths
        $basePath = '/var/www/html/apimtx';
        $publicPath = $basePath . '/public';
        $logPath = $basePath . '/storage/logs';

        // // ✅ 1. Error Bucket → Keep 30 days
        // $folders = [
        //     $publicPath . '/Error_Bucket',
        //     $publicPath . '/Error_Bucket_p1p2'
        // ];

        // foreach ($folders as $folder) {
        //     if (File::exists($folder)) {
        //         foreach (File::directories($folder) as $dir) {
        //             $lastModified = Carbon::createFromTimestamp(File::lastModified($dir));

        //             if ($now->diffInDays($lastModified) > 30) {
        //                 File::deleteDirectory($dir);
        //             }
        //         }
        //     }
        // }

        // ✅ 2. Logs → Keep only 1 day
        if (File::exists($logPath)) {
            foreach (File::files($logPath) as $file) {

                $fileName = $file->getFilename();
                $fileDate = Carbon::createFromTimestamp($file->getMTime());

                if ($now->diffInHours($fileDate) > 24) {

                    if (
                        str_contains($fileName, 'laravel') ||
                        str_contains($fileName, 'mtxinfra') ||
                        str_contains($fileName, 'p1p2') ||
                        str_contains($fileName, 'smartcall')
                    ) {
                        File::delete($file);
                    }
                }
            }
        }
    }

    /**
     * Daily BSS-style TT SLA summary: HTML table + short observations, mailed via same transport as other daily auto-mails.
     *
     * Data source (first match wins):
     * - use_sample / demo: fixed sample rows (testing only)
     * - rows: manual override array of { criteria, total, strategic, hub }
     * - default: same TT universe as sendDailySlaMail for report_date; SLA % = min(100, elapsed / MTX_MTTR * 100)
     *   with elapsed from alarm_created_at to min(ClosedTime, end of report_date); if MTTR missing/invalid,
     *   fallback = (distinct valid call levels within 20 min) / 11 * 100 (same validity rules as sendDailySlaMail).
     *
     * Optional: report_date (Y-m-d, default yesterday), to, cc, subject, attention_name, signer_name
     */
    public function sendDailyTtReportWithSummaryMail(Request $request)
    {
        try {
            $useSample = $request->boolean('use_sample') || $request->boolean('demo');
            $rows = $request->input('rows');

            $reportDate = Carbon::parse($request->input('report_date', Carbon::yesterday()->toDateString()))->startOfDay();

            if ($useSample) {
                $rows = $this->sampleDailyTtSlaSummaryRows();
                $rowSource = 'sample';
            } elseif (is_array($rows) && count($rows) > 0) {
                $rowSource = 'request';
            } else {
                $rows = $this->buildDynamicDailyTtSlaSummaryRows($reportDate);
                $rowSource = 'dynamic';
            }

            $normalized = $this->normalizeTtSlaSummaryRows($rows);
            if ($normalized === null) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Each row must include criteria, total, strategic, hub (numeric).',
                ], 422);
            }

            $table = $this->buildTtSlaSummaryTableData($normalized);
            $summaryLines = $this->buildTtSlaSummaryObservations(
                $table,
                $request->input('attention_name', 'Vinay')
            );

            $displayDate = $reportDate->format('d M Y');
            $subject = $request->input('subject', 'Daily BSS Report Summary - ' . $displayDate);

            $signer = $request->input('signer_name', 'Pratyush Srivastava');
            $html = $this->renderDailyTtSlaSummaryMailHtml(
                $table,
                $summaryLines,
                $signer,
                $displayDate
            );

            $csvDir = public_path('csvAttech');
            if (!is_dir($csvDir)) {
                mkdir($csvDir, 0755, true);
            }
            $attachName = 'TT_SLA_summary_note_' . $reportDate->format('Y-m-d') . '.txt';
            $attachPath = $csvDir . DIRECTORY_SEPARATOR . $attachName;
            file_put_contents(
                $attachPath,
                "Classification: C2 - VI Internal\r\nSummary is in the HTML body.\r\nDate: {$displayDate}\r\n"
            );

            $defaultTo = "ankit.singh@cloudcatch.co";
            $defaultCc = "ankit.singh@cloudcatch.co";

            $to = preg_replace('/\s+/', ' ', trim((string) $request->input('to', $defaultTo)));
            $cc = preg_replace('/\s+/', ' ', trim((string) $request->input('cc', $defaultCc)));

            CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $html,
                $attachName
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Summary mail sent',
                'subject' => $subject,
                'row_source' => $rowSource,
                'report_date' => $reportDate->toDateString(),
                'total_tts' => $table['sum_total'],
            ]);
        } catch (\Exception $e) {
            \Log::error('Daily TT summary mail error: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /** @return array<int, string> */
    private function criteriaOrderForTtSlaSummary(): array
    {
        return ['0%', '1% to 10%', '10% to 20%', '20% to 50%', '50% to 75%', '75% to 90%', '>90% to <100%', '100%'];
    }

    /**
     * Same filters / joins as sendDailySlaMail so the summary matches that TT population.
     */
    private function baseQueryForDailyTtSlaSummary(Carbon $reportDate)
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
            'mtx_tbl_nds_alarm.MTX_MTTR',
            'mtx_tbl_nds_alarm.ClosedTime',
            'tbl_esclation_matrix.SITE_TYPE',
            'tbl_esclation_matrix.Site_Name'
        )
            ->with(['callHistory'])
            ->leftJoin('tbl_esclation_matrix', function ($join) {
                $join->on('mtx_tbl_nds_alarm.MTX_NODE_NAME', '=', 'tbl_esclation_matrix.NODE_NAME')
                    ->orOn('mtx_tbl_nds_alarm.MTX_NSSID', '=', 'tbl_esclation_matrix.NSS_ID')
                    ->where('mtx_tbl_nds_alarm.CATEGORY', '=', 'BSS');
            })
            ->whereNotIn('mtx_tbl_nds_alarm.id', $alarmIds)
            ->where(function ($q) {
                $q->where('mtx_tbl_nds_alarm.Domain', '=', 'BSS');
            })
            ->whereDate('mtx_tbl_nds_alarm.CREATED_AT', $reportDate)
            ->where(function ($q) {
                $q->where('mtx_tbl_nds_alarm.CATEGORY', '!=', 'BSS')
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('mtx_tbl_nds_alarm.MTX_NSSID')
                            ->whereNotNull('tbl_esclation_matrix.SITE_TYPE')
                            ->where('tbl_esclation_matrix.SITE_TYPE', '!=', 'MTX');
                    });
            })
            ->where(function ($q) {
                $blocked = [
                    'RCA: AC_FAIL',
                    'RCA: DG_FAIL_TO_START',
                    'RCA: RECTIFIER_FAIL',
                ];

                $q->where('tbl_esclation_matrix.SITE_TYPE', '!=', 'HUB')
                    ->orWhereNotIn('mtx_tbl_nds_alarm.RCA', $blocked);
            });
    }

    /**
     * MTX_MTTR as plain minutes, or strings like "02h 30m" / "2h" / "45m".
     */
    private function parseMttrMinutes($mttr): float
    {
        if ($mttr === null || $mttr === '') {
            return 0.0;
        }
        if (is_numeric($mttr)) {
            $v = (float) $mttr;

            return $v > 0 ? $v : 0.0;
        }
        $s = trim((string) $mttr);
        if ($s === '') {
            return 0.0;
        }
        if (preg_match('/(\d+)\s*h(?:\s*(\d+)\s*m)?/iu', $s, $m)) {
            $h = (int) ($m[1] ?? 0);
            $min = isset($m[2]) ? (int) $m[2] : 0;

            return (float) max(0, $h * 60 + $min);
        }
        if (preg_match('/(\d+)\s*m(?:in)?/iu', $s, $m)) {
            return max(0.0, (float) $m[1]);
        }

        return 0.0;
    }

    private function bucketLabelForSlaPercent(float $p): string
    {
        if ($p <= 0) {
            return '0%';
        }
        if ($p <= 10) {
            return '1% to 10%';
        }
        if ($p <= 20) {
            return '10% to 20%';
        }
        if ($p <= 50) {
            return '20% to 50%';
        }
        if ($p <= 75) {
            return '50% to 75%';
        }
        if ($p <= 90) {
            return '75% to 90%';
        }
        if ($p < 100) {
            return '>90% to <100%';
        }

        return '100%';
    }

    private function countValidDistinctCallLevelsForSummary(MTX_Alarm $alarm): int
    {
        try {
            $createdAt = Carbon::parse($alarm->alarm_created_at);
        } catch (\Throwable $e) {
            return 0;
        }

        $seen = [];
        foreach ($alarm->callHistory as $call) {
            if (!$call->call_id || !$call->call_duration || (float) $call->call_duration <= 0) {
                continue;
            }
            try {
                if (Carbon::parse($call->created_at)->diffInMinutes($createdAt) > 20) {
                    continue;
                }
            } catch (\Throwable $e) {
                continue;
            }
            if (preg_match('/^L(\d{1,2})$/', (string) $call->person_level, $m)) {
                $lv = (int) $m[1];
                if ($lv >= 1 && $lv <= 11) {
                    $seen[$lv] = true;
                }
            }
        }

        return count($seen);
    }

    /**
     * Consumption % at end of report_date: elapsed vs MTTR, else call-ladder fallback.
     */
    private function computeSlaProgressPercentForSummary(MTX_Alarm $alarm, Carbon $snapshotEnd): float
    {
        try {
            $createdAt = Carbon::parse($alarm->alarm_created_at);
        } catch (\Throwable $e) {
            return 0.0;
        }

        if ($createdAt->greaterThan($snapshotEnd)) {
            return 0.0;
        }

        $closedAt = null;
        if (!empty($alarm->ClosedTime) && $alarm->ClosedTime !== '0000-00-00 00:00:00') {
            try {
                $closedAt = Carbon::parse($alarm->ClosedTime);
            } catch (\Throwable $e) {
                $closedAt = null;
            }
        }

        $end = $snapshotEnd;
        if ($closedAt !== null && $closedAt->lessThanOrEqualTo($snapshotEnd)) {
            $end = $closedAt;
        }

        $elapsed = max(0, $createdAt->diffInMinutes($end));
        $mttrMin = $this->parseMttrMinutes($alarm->MTX_MTTR);
        if ($mttrMin > 0) {
            return min(100.0, ($elapsed / $mttrMin) * 100.0);
        }

        $n = $this->countValidDistinctCallLevelsForSummary($alarm);

        return min(100.0, ($n / 11.0) * 100.0);
    }

    /**
     * @return array<int, array{criteria:string,total:int,strategic:int,hub:int}>
     */
    private function buildDynamicDailyTtSlaSummaryRows(Carbon $reportDate): array
    {
        $buckets = [];
        foreach ($this->criteriaOrderForTtSlaSummary() as $c) {
            $buckets[$c] = ['total' => 0, 'strategic' => 0, 'hub' => 0];
        }

        $snapshotEnd = $reportDate->copy()->endOfDay();

        $this->baseQueryForDailyTtSlaSummary($reportDate)->chunk(500, function ($alarms) use (&$buckets, $snapshotEnd) {
            foreach ($alarms as $value) {
                $pct = $this->computeSlaProgressPercentForSummary($value, $snapshotEnd);
                $label = $this->bucketLabelForSlaPercent($pct);
                $buckets[$label]['total']++;
                $st = strtoupper(trim((string) ($value->SITE_TYPE ?? '')));
                if ($st === 'STRATEGIC') {
                    $buckets[$label]['strategic']++;
                } elseif ($st === 'HUB') {
                    $buckets[$label]['hub']++;
                }
            }
        });

        $rows = [];
        foreach ($this->criteriaOrderForTtSlaSummary() as $c) {
            $rows[] = [
                'criteria' => $c,
                'total' => $buckets[$c]['total'],
                'strategic' => $buckets[$c]['strategic'],
                'hub' => $buckets[$c]['hub'],
            ];
        }

        return $rows;
    }

    /** @return array<int, array{criteria:string,total:int,strategic:int,hub:int}> */
    private function sampleDailyTtSlaSummaryRows(): array
    {
        return [
            ['criteria' => '0%', 'total' => 50, 'strategic' => 14, 'hub' => 36],
            ['criteria' => '1% to 10%', 'total' => 59, 'strategic' => 59, 'hub' => 0],
            ['criteria' => '10% to 20%', 'total' => 208, 'strategic' => 32, 'hub' => 176],
            ['criteria' => '20% to 50%', 'total' => 179, 'strategic' => 57, 'hub' => 122],
            ['criteria' => '50% to 75%', 'total' => 29, 'strategic' => 4, 'hub' => 25],
            ['criteria' => '75% to 90%', 'total' => 15, 'strategic' => 1, 'hub' => 14],
            ['criteria' => '>90% to <100%', 'total' => 0, 'strategic' => 0, 'hub' => 0],
            ['criteria' => '100%', 'total' => 7, 'strategic' => 0, 'hub' => 7],
        ];
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, array{criteria:string,total:int,strategic:int,hub:int}>|null
     */
    private function normalizeTtSlaSummaryRows(array $rows): ?array
    {
        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r)) {
                return null;
            }
            $c = isset($r['criteria']) ? trim((string) $r['criteria']) : '';
            if ($c === '') {
                return null;
            }
            foreach (['total', 'strategic', 'hub'] as $k) {
                if (!array_key_exists($k, $r) || !is_numeric($r[$k])) {
                    return null;
                }
            }
            $out[] = [
                'criteria' => $c,
                'total' => (int) $r['total'],
                'strategic' => (int) $r['strategic'],
                'hub' => (int) $r['hub'],
            ];
        }

        return $out;
    }

    /**
     * @param  array<int, array{criteria:string,total:int,strategic:int,hub:int}>  $rows
     * @return array{
     *   body: array<int, array{criteria:string,total:int,total_pct:float,strategic:int,strategic_pct:float,hub:int,hub_pct:float}>,
     *   sum_total:int,
     *   sum_strategic:int,
     *   sum_hub:int
     * }
     */
    private function buildTtSlaSummaryTableData(array $rows): array
    {
        $sumT = 0;
        $sumS = 0;
        $sumH = 0;
        foreach ($rows as $r) {
            $sumT += $r['total'];
            $sumS += $r['strategic'];
            $sumH += $r['hub'];
        }

        $body = [];
        foreach ($rows as $r) {
            $body[] = [
                'criteria' => $r['criteria'],
                'total' => $r['total'],
                'total_pct' => $sumT > 0 ? ($r['total'] * 100.0 / $sumT) : 0.0,
                'strategic' => $r['strategic'],
                'strategic_pct' => $sumS > 0 ? ($r['strategic'] * 100.0 / $sumS) : 0.0,
                'hub' => $r['hub'],
                'hub_pct' => $sumH > 0 ? ($r['hub'] * 100.0 / $sumH) : 0.0,
            ];
        }

        return [
            'body' => $body,
            'sum_total' => $sumT,
            'sum_strategic' => $sumS,
            'sum_hub' => $sumH,
        ];
    }

    /**
     * @param  array{
     *   body: array<int, array{criteria:string,total:int,total_pct:float,strategic:int,strategic_pct:float,hub:int,hub_pct:float}>,
     *   sum_total:int,
     *   sum_strategic:int,
     *   sum_hub:int
     * } $table
     * @return array<int, string>
     */
    private function buildTtSlaSummaryObservations(array $table, string $attentionName): array
    {
        $lines = [];
        $byCriteria = [];
        foreach ($table['body'] as $r) {
            $byCriteria[$r['criteria']] = $r;
        }

        if (isset($byCriteria['0%']) && $byCriteria['0%']['total'] > 0) {
            $t = $byCriteria['0%']['total'];
            $s = $byCriteria['0%']['strategic'];
            $lines[] = "{$t} TTs calling not done and it includes {$s} TTs for STRATEGIC Sites, which is not at all acceptable.";
        }

        if (isset($byCriteria['75% to 90%'])) {
            $pct = (int) round($byCriteria['75% to 90%']['total_pct']);
            $lines[] = "Only {$pct}% TTs are meeting 50% SLA, which is equally a grave concern.";
        }

        $nm = trim($attentionName) !== '' ? trim($attentionName) : 'Team';
        $lines[] = "{$nm} - This performance needs immediate attention, hope you must be following it earlier as well and taking steps for improvement.";

        return $lines;
    }

    /**
     * @param  array{
     *   body: array<int, array{criteria:string,total:int,total_pct:float,strategic:int,strategic_pct:float,hub:int,hub_pct:float}>,
     *   sum_total:int,
     *   sum_strategic:int,
     *   sum_hub:int
     * } $table
     * @param  array<int, string>  $summaryLines
     */
    private function renderDailyTtSlaSummaryMailHtml(array $table, array $summaryLines, string $signer, string $displayDate): string
    {
        $pct = static function (float $v): string {
            return (string) (int) round($v) . '%';
        };

        $th = 'background:#c00000;color:#ffffff;padding:8px 10px;border:1px solid #000;font-weight:bold;';
        $td = 'padding:6px 10px;border:1px solid #000;text-align:center;';
        $tdL = 'padding:6px 10px;border:1px solid #000;text-align:left;';

        $rowsHtml = '';
        foreach ($table['body'] as $r) {
            $rowsHtml .= '<tr>';
            $rowsHtml .= '<td style="' . $tdL . '">' . htmlspecialchars($r['criteria'], ENT_QUOTES, 'UTF-8') . '</td>';
            $rowsHtml .= '<td style="' . $td . '">' . (int) $r['total'] . '</td>';
            $rowsHtml .= '<td style="' . $td . '">' . $pct($r['total_pct']) . '</td>';
            $rowsHtml .= '<td style="' . $td . '">' . (int) $r['strategic'] . '</td>';
            $rowsHtml .= '<td style="' . $td . '">' . $pct($r['strategic_pct']) . '</td>';
            $rowsHtml .= '<td style="' . $td . '">' . (int) $r['hub'] . '</td>';
            $rowsHtml .= '<td style="' . $td . '">' . $pct($r['hub_pct']) . '</td>';
            $rowsHtml .= '</tr>';
        }

        $rowsHtml .= '<tr style="font-weight:bold;">';
        $rowsHtml .= '<td style="' . $tdL . '">Total</td>';
        $rowsHtml .= '<td style="' . $td . '">' . (int) $table['sum_total'] . '</td>';
        $rowsHtml .= '<td style="' . $td . '">100%</td>';
        $rowsHtml .= '<td style="' . $td . '">' . (int) $table['sum_strategic'] . '</td>';
        $rowsHtml .= '<td style="' . $td . '">100%</td>';
        $rowsHtml .= '<td style="' . $td . '">' . (int) $table['sum_hub'] . '</td>';
        $rowsHtml .= '<td style="' . $td . '">100%</td>';
        $rowsHtml .= '</tr>';

        $list = '';
        foreach ($summaryLines as $line) {
            $list .= '<p style="margin:10px 0;">' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</p>';
        }

        $signerH = htmlspecialchars($signer, ENT_QUOTES, 'UTF-8');

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#000;">'
            . '<p style="margin:0 0 8px 0;"><em>Classification: C2 - VI Internal</em></p>'
            . '<p>Hi,</p>'
            . '<p>Please find the summary for TTs meeting SLA, which is very alarming and needs to be worked on.</p>'
            . '<p style="color:#666;font-size:12px;">Report date: ' . htmlspecialchars($displayDate, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<table style="border-collapse:collapse;margin:16px 0;width:100%;max-width:900px;">'
            . '<thead><tr>'
            . '<th style="' . $th . '">Criteria</th>'
            . '<th style="' . $th . '">TTs met SLA</th>'
            . '<th style="' . $th . '">% Contribution</th>'
            . '<th style="' . $th . '">STRATEGIC</th>'
            . '<th style="' . $th . '">% Contribution</th>'
            . '<th style="' . $th . '">HUB</th>'
            . '<th style="' . $th . '">% Contribution</th>'
            . '</tr></thead><tbody>' . $rowsHtml . '</tbody></table>'
            . $list
            . '<p style="margin-top:24px;"><span style="color:#c00000;font-weight:bold;">' . $signerH . '</span><br>'
            . 'Corporate Technology - SNOC<br>Vodafone Idea Limited (formerly Idea Cellular Limited)</p>'
            . '</body></html>';
    }


    //nss report
  


    //nss new fun
     public function dailyNssAutoMail()
    {
        try {
            $yesterday = \Carbon\Carbon::yesterday()->toDateString();
            //$yesterday = \Carbon\Carbon::create(2026, 6, 16)->toDateString();
            $lastMonthStart = \Carbon\Carbon::now()->subMonthNoOverflow()->startOfMonth()->toDateString();
            $lastMonthEnd = \Carbon\Carbon::now()->subMonthNoOverflow()->endOfMonth()->toDateString();

            $alarmNameMap = [];


            $thresholdMinutesByAlarm = [
                'PAC fail (Common Alarm)'                       => 5,
                'PAC Input fail'                                => 5,
                'High Room Temperature'                         => 1,
                'DG Fail To Start'                              => 5,
                'Fire Alarm'                                    => 1,
                'UPS Mains Fail'                                => 5,
                'Battery Voltage Low / LOW DC'                  => 5,
                'UPS Rectifier Module Fail / UPS Inverter Fail' => 5,
                'UPS Breaker / Fuse Fail'                       => 5,
                'Load on UPS battery'                           => 5,
                'UPS Low Battery'                               => 5,
                'Intelisplit Input Fail'                        => 5,
                'UCS Input fail'                                => 5,
                'Node Down'                                     => 1,
                'MUX Communication Fail'                        => 5,
                'PAC fail'                                      => 5,
];

            $fetchRecords = function ($startDate, $endDate) use ($thresholdMinutesByAlarm) {
                return MTX_Alarm::select(
                    'id',
                    'mtx_tbl_nds_alarm.MTX_HPSM_TT',
                    'mtx_tbl_nds_alarm.MTX_SPAN_CIR_NAME',
                    'mtx_tbl_nds_alarm.MTX_DOMAIN',
                    'mtx_tbl_nds_alarm.MTX_NSSID',
                    'mtx_tbl_nds_alarm.MTX_SITE_NAME',
                    'mtx_tbl_nds_alarm.rca_name',
                    'mtx_tbl_nds_alarm.RCA',
                    'mtx_tbl_nds_alarm.MTX_HPSM_TT_CREATION_TIME',
                    'tbl_esclation_matrix.SITE_TYPE',
                    'mtx_tbl_nds_alarm.MTX_ALARM_START_DATE',
                    'mtx_tbl_nds_alarm.MTX_ALARM_START_TIME',
                    'mtx_tbl_nds_alarm.json_rcvd_time',
                    'mtx_tbl_nds_alarm.MTX_HPSM_TT_CREATION_DATE',
                    'mtx_tbl_nds_alarm.MTX_ALARM_END_DATE',
                    'mtx_tbl_nds_alarm.ClosedTime',
                    'mtx_tbl_nds_alarm.CREATED_AT',
                    'tbl_esclation_matrix.Site_Name',
                    'mtx_tbl_nds_alarm.IP_VENDOR',
                    DB::raw("CONCAT(
                        LPAD(FLOOR(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_HPSM_TT_CREATION_DATE) / 3600), 2, '0'), ':',
                        LPAD(FLOOR(MOD(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_HPSM_TT_CREATION_DATE) / 60, 60)), 2, '0'), ':',
                        LPAD(MOD(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_HPSM_TT_CREATION_DATE), 60), 2, '0')
                    ) as hpstt_mttr"),
                    DB::raw("CONCAT(
                        LPAD(FLOOR(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_ALARM_END_DATE) / 3600), 2, '0'), ':',
                        LPAD(FLOOR(MOD(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_ALARM_END_DATE) / 60, 60)), 2, '0'), ':',
                        LPAD(MOD(TIMESTAMPDIFF(SECOND, MTX_ALARM_START_DATE, MTX_ALARM_END_DATE), 60), 2, '0')
                    ) as dt_mttr"),
                    DB::raw("CONCAT(
                        LPAD(FLOOR(TIMESTAMPDIFF(SECOND, CREATED_AT, ClosedTime) / 3600), 2, '0'), ':',
                        LPAD(FLOOR(MOD(TIMESTAMPDIFF(SECOND, CREATED_AT, ClosedTime) / 60, 60)), 2, '0'), ':',
                        LPAD(MOD(TIMESTAMPDIFF(SECOND, CREATED_AT, ClosedTime), 60), 2, '0')
                    ) as sd_mttr")
                )
                     ->join('tbl_esclation_matrix', 'mtx_tbl_nds_alarm.MTX_NODE_NAME', '=', 'tbl_esclation_matrix.Node_Name')
                    ->whereBetween('CREATED_AT', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
                    ->where(function ($q) {
                        $q->where(function ($sub) {
                            $sub->whereIn('rca_name', 
                            [
                                'PAC fail (Common Alarm)',
                                'PAC Input fail'
                            ])
                            ->where('IS_BUNCH_TT', 'YES');
                        })
                        ->orWhere(function ($sub) {
                            $sub->whereNotIn('rca_name', 
                            [
                                'PAC fail (Common Alarm)',
                                'PAC Input fail'
                            ])
                            ->where('IS_BUNCH_TT', 'NO');
                        });
                    })
                    //->whereIn('rca_name', array_keys($thresholdMinutesByAlarm))
                    ->whereIn('rca_name', [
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
                    ])

                    ->get();
            };

            $prepareReportData = function ($records) use ($thresholdMinutesByAlarm) {
                $alarmNameMap = [];

            
                $breachRows = [];
                $delayBucketsByAlarm = [];
                $totalCountByAlarm = [
                    'PAC fail (Common Alarm)' => 0,
                    'PAC Input fail'          => 0,
                    'High Room Temperature'   => 0,
                    'DG Fail To Start'        => 0,
                    'Fire Alarm'              => 0,
                    'UPS Mains Fail'          => 0,
                    'Battery Voltage Low / LOW DC' => 0,
                    'UPS Rectifier Module Fail / UPS Inverter Fail' => 0,
                    'UPS Breaker / Fuse Fail' => 0,
                    'Load on UPS battery'=> 0,
                    'UPS Low Battery' => 0,
                    'Intelisplit Input Fail' => 0,
                    'UCS Input fail' => 0,
                    'Node Down' => 0,
                    'MUX Communication Fail' => 0,
                    'PAC fail' => 0,
                ];
                $breachCountByAlarm = $totalCountByAlarm;

                foreach ($thresholdMinutesByAlarm as $alarm => $val) {
                    $delayBucketsByAlarm[$alarm] = [
                        '2-12' => 0,
                        '12-30' => 0,
                        '30-60' => 0,
                        '60-180' => 0,
                        '>180' => 0,
                        'total' => 0
                    ];
                }

                foreach ($records as $r) {
                    if (isset($alarmNameMap[$r->rca_name])) {
                        $r->rca_name = $alarmNameMap[$r->rca_name];
                    }

                    if (isset($totalCountByAlarm[$r->rca_name])) {
                        $totalCountByAlarm[$r->rca_name]++;
                    }

                    $threshold = $thresholdMinutesByAlarm[$r->rca_name] ?? null;
                    $delayMinutes = null;
                    $breach = 'NO';
                    $calcResult = null;
                    $alarmStartForCalc = null;
                    $ttCreationForCalc = null;

                    if (!empty($r->MTX_ALARM_START_DATE)) {
                        try {
                            $alarmStartForCalc = \Carbon\Carbon::parse($r->MTX_ALARM_START_DATE, 'UTC');
                        } catch (\Exception $e) {
                            $alarmStartForCalc = null;
                        }
                    }

                    if (!empty($r->MTX_HPSM_TT_CREATION_DATE)) {
                        try {
                            $ttCreationForCalc = \Carbon\Carbon::parse($r->MTX_HPSM_TT_CREATION_DATE, 'UTC');
                        } catch (\Exception $e) {
                            $ttCreationForCalc = null;
                        }
                    }

                    if ($alarmStartForCalc && $ttCreationForCalc && $threshold !== null) {
                        $delayMinutes = $alarmStartForCalc->diffInMinutes($ttCreationForCalc, false);
                        $calcResult = $threshold . " min";
                        $breach = $delayMinutes > $threshold ? 'YES' : 'NO';
                    }

                    if ($delayMinutes !== null && isset($delayBucketsByAlarm[$r->rca_name])) {
                        $delayBucketsByAlarm[$r->rca_name]['total']++;
                        if ($delayMinutes > 2 && $delayMinutes <= 12) {
                            $delayBucketsByAlarm[$r->rca_name]['2-12']++;
                        } elseif ($delayMinutes > 12 && $delayMinutes <= 30) {
                            $delayBucketsByAlarm[$r->rca_name]['12-30']++;
                        } elseif ($delayMinutes > 30 && $delayMinutes <= 60) {
                            $delayBucketsByAlarm[$r->rca_name]['30-60']++;
                        } elseif ($delayMinutes > 60 && $delayMinutes <= 180) {
                            $delayBucketsByAlarm[$r->rca_name]['60-180']++;
                        } elseif ($delayMinutes > 180) {
                            $delayBucketsByAlarm[$r->rca_name]['>180']++;
                        }
                    }

                    if ($breach === 'YES' && $alarmStartForCalc && $ttCreationForCalc && $delayMinutes >= $threshold) {
                        if (isset($breachCountByAlarm[$r->rca_name])) {
                            $breachCountByAlarm[$r->rca_name]++;
                        }

                        $breachRows[] = [
                            'id' => $r->id,
                            'tt' => $r->MTX_HPSM_TT,
                            'domain' => $r->MTX_DOMAIN,
                            'circle' => $r->MTX_SPAN_CIR_NAME,
                            'alarm' => $r->rca_name,
                            'nssid' => $r->MTX_NSSID,
                            'site' => $r->MTX_SITE_NAME,
                            'MTX_ALARM_START_DATE' => $r->MTX_ALARM_START_DATE,
                            'MTX_HPSM_TT_CREATION_DATE' => $r->MTX_HPSM_TT_CREATION_DATE,
                            'ClosedTime' => $r->ClosedTime,
                            'SITE_TYPE' => $r->SITE_TYPE,
                            'Site_Name' => $r->Site_Name,
                            'IP_VENDOR' => $r->IP_VENDOR,
                            'calc' => $calcResult,
                            'hpstt_mttr' => $r->hpstt_mttr,
                            'RCA' => $r->RCA,
                            'CREATED_AT' => $r->CREATED_AT,
                            'MTX_ALARM_END_DATE' => $r->MTX_ALARM_END_DATE,
                            'dt_mttr' => $r->dt_mttr,
                            'sd_mttr' => $r->sd_mttr,
                        ];
                    }
                }

                $skipBucketRCA = [];



                foreach ($skipBucketRCA as $rca) {
                    if (isset($delayBucketsByAlarm[$rca])) {
                        $delayBucketsByAlarm[$rca]['2-12'] = 0;
                    }
                }

                $percentageBuckets = [];
                foreach ($delayBucketsByAlarm as $alarm => $buckets) {
                    $total = $buckets['total'];
                    if (in_array($alarm, $skipBucketRCA, true)) {
                        $total = $total - $buckets['2-12'];
                    }
                    if ($total <= 0) {
                        $percentageBuckets[$alarm] = [
                            '2-12'   => 0,
                            '12-30'  => 0,
                            '30-60'  => 0,
                            '60-180' => 0,
                            '>180'   => 0,
                        ];
                        continue;
                    }
                    $percentageBuckets[$alarm] = [
                        '2-12'   => in_array($alarm, $skipBucketRCA, true) ? 0 : round(($buckets['2-12'] / $total) * 100, 2),
                        '12-30'  => round(($buckets['12-30'] / $total) * 100, 2),
                        '30-60'  => round(($buckets['30-60'] / $total) * 100, 2),
                        '60-180' => round(($buckets['60-180'] / $total) * 100, 2),
                        '>180'   => round(($buckets['>180'] / $total) * 100, 2),
                    ];
                }

                return [
                    'breachRows' => $breachRows,
                    'delayBucketsByAlarm' => $delayBucketsByAlarm,
                    'percentageBuckets' => $percentageBuckets,
                    'totalCountByAlarm' => $totalCountByAlarm,
                    'breachCountByAlarm' => $breachCountByAlarm,
                ];
            };

            $dailyData = $prepareReportData($fetchRecords($yesterday, $yesterday));
            $lastMonthData = $prepareReportData($fetchRecords($lastMonthStart, $lastMonthEnd));

            $reportLabels = [
            'PAC fail (Common Alarm)'                       => 'PAC FAIL (COMMON)',
            'PAC Input fail'                                => 'PAC INPUT FAIL',
            'High Room Temperature'                         => 'HIGH ROOM TEMP',
            'DG Fail To Start'                              => 'DG FAIL TO START',
            'Fire Alarm'                                    => 'FIRE ALARM',
            'UPS Mains Fail'                                => 'UPS MAINS FAIL',
            'Battery Voltage Low / LOW DC'                  => 'BATTERY VOLTAGE LOW',
            'UPS Rectifier Module Fail / UPS Inverter Fail' => 'UPS RECTIFIER FAIL',
            'UPS Breaker / Fuse Fail'                       => 'UPS BREAKER FAIL',
            'Load on UPS battery'                           => 'LOAD ON UPS BATTERY',
            'UPS Low Battery'                               => 'UPS LOW BATTERY',
            'Intelisplit Input Fail'                        => 'INTELISPLIT INPUT FAIL',
            'UCS Input fail'                                => 'UCS INPUT FAIL',
            'Node Down'                                     => 'NODE DOWN',
            'MUX Communication Fail'                        => 'MUX COMM FAIL',
            'PAC fail'                                      => 'PAC FAIL',
];

            $cntPacCommon = $dailyData['breachCountByAlarm']['PAC fail (Common Alarm)'] ?? 0;
            $cntPacInput = $dailyData['breachCountByAlarm']['PAC Input fail'] ?? 0;
            $cntHighTemp = $dailyData['breachCountByAlarm']['High Room Temperature'] ?? 0;
            $cntDgFail = $dailyData['breachCountByAlarm']['DG Fail To Start'] ?? 0;
            $cntFireAlarm = $dailyData['breachCountByAlarm']['Fire Alarm'] ?? 0;
            $cntUpsMains = $dailyData['breachCountByAlarm']['UPS Mains Fail'] ?? 0;

            $cntBatteryLow = $dailyData['breachCountByAlarm']['Battery Voltage Low / LOW DC'] ?? 0;
            $cntUpsRectifier = $dailyData['breachCountByAlarm']['UPS Rectifier Module Fail / UPS Inverter Fail'] ?? 0;
            $cntUpsBreaker = $dailyData['breachCountByAlarm']['UPS Breaker / Fuse Fail'] ?? 0;
            $cntLoadOnUps = $dailyData['breachCountByAlarm']['Load on UPS battery'] ?? 0;
            $cntUpsLowBattery = $dailyData['breachCountByAlarm']['UPS Low Battery'] ?? 0;
            $cntIntelisplit = $dailyData['breachCountByAlarm']['Intelisplit Input Fail'] ?? 0;
            $cntUcsInput = $dailyData['breachCountByAlarm']['UCS Input fail'] ?? 0;
            $cntNodeDown = $dailyData['breachCountByAlarm']['Node Down'] ?? 0;
            $cntMuxComm = $dailyData['breachCountByAlarm']['MUX Communication Fail'] ?? 0;
            $cntPacFail = $dailyData['breachCountByAlarm']['PAC fail'] ?? 0;

            // Build HTML email content (only Threshold Summary table)
            $mail_content = '
        <html>
        <head>
            <style>
                body { font-family: Arial, Helvetica, sans-serif; background-color: #f0f0f0; }
                .container {margin: 0 auto; padding: 20px; background-color: #fff; border-radius: 5px; }
                table { width: 100%; border-collapse: collapse; border: 1px solid #ccc; margin-bottom: 10px; font-size:11px; }
                th, td { border: 1px solid #ccc; padding: 8px; text-align: center; }
                .firstHeader{ background-color:#17A2B8; color:#fff; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="firstHeader" style="padding: 10px; font-weight: bold; text-align:center; margin-bottom:8px;">
					HPSM TTs Created Beyond Threshold Limits - ' . $yesterday . '
                </div>
                <table style="width:100%; border-collapse:collapse; font-size:12px;">

    <tr style="background:#17A2B8; color:#fff;">
        <th colspan="17" style="padding:10px;">Threshold Summary</th>
    </tr>

    <tr style="background:#f2f2f2;">
        <th></th>
        <th>PAC FAIL (COMMON)</th>
        <th>PAC INPUT FAIL</th>
        <th>HIGH ROOM TEMP</th>
        <th>DG FAIL TO START</th>
        <th>FIRE ALARM</th>
        <th>UPS MAINS FAIL</th>

        <th>Battery Voltage Low / LOW DC</th>
        <th>UPS Rectifier Module Fail / UPS Inverter Fail</th>
        <th>UPS Breaker / Fuse Fail</th>
        <th>Load on UPS battery</th>
        <th>UPS Low Battery</th>
        <th>Intelisplit Input Fail</th>

        <th>UCS Input fail</th>
        <th>Node Down</th>
        <th>MUX Communication Fail</th>
        <th>PAC fail</th>

    </tr>

    <tr>
        <td><b>Threshold</b></td>
          <td>5 mins</td>
          <td>5 mins</td>
          <td>1 min</td>
          <td>5 mins</td>
          <td>1 min</td>
          <td>5 mins</td>

          <td>5 mins</td>
          <td>5 mins</td>
          <td>5 mins</td>
          <td>5 mins</td>
          <td>5 mins</td>
          <td>5 mins</td>

          <td>5 mins</td>
          <td>1 mins</td>
          <td>5 mins</td>
          <td>5 mins</td>
         
          

    </tr>

    <tr>
        <td><b>Breach Count</b></td>
        
        <td>' . $cntPacCommon . '</td>
        <td>' . $cntPacInput . '</td>
        <td>' . $cntHighTemp . '</td>
        <td>' . $cntDgFail . '</td>
        <td>' . $cntFireAlarm . '</td>
        <td>' . $cntUpsMains . '</td>

        <td>' . $cntBatteryLow . '</td>
        <td>' . $cntUpsRectifier . '</td>
        <td>' . $cntUpsBreaker . '</td>
        <td>' . $cntLoadOnUps . '</td>
        <td>' . $cntUpsLowBattery . '</td>
        <td>' . $cntIntelisplit . '</td>
        <td>' . $cntUcsInput . '</td>
        <td>' . $cntNodeDown . '</td>
        <td>' . $cntMuxComm . '</td>
        <td>' . $cntPacFail . '</td>
    </tr>

    <tr>
    <td><b>Total Alarm Count</b></td>
    <td>' . ($dailyData['totalCountByAlarm']['PAC fail (Common Alarm)'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['PAC Input fail'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['High Room Temperature'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['DG Fail To Start'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['Fire Alarm'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['UPS Mains Fail'] ?? 0) . '</td>

     <td>' . ($dailyData['totalCountByAlarm']['Battery Voltage Low / LOW DC'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['UPS Rectifier Module Fail / UPS Inverter Fail'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['UPS Breaker / Fuse Fail'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['Load on UPS battery'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['UPS Low Battery'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['Intelisplit Input Fail'] ?? 0) . '</td>

     <td>' . ($dailyData['totalCountByAlarm']['UCS Input fail'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['Node Down'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['MUX Communication Fail'] ?? 0) . '</td>
    <td>' . ($dailyData['totalCountByAlarm']['PAC fail'] ?? 0) . '</td>
</tr>

</table>

<br>

<table style="width:100%; border-collapse:collapse; font-size:12px;">

    <tr style="background:#17A2B8; color:#fff;">
        <th colspan="17" style="padding:10px;">Delay Distribution</th>
    </tr>

    <tr style="background:#f2f2f2;">
        <th>Time Bucket</th>
        <th>PAC FAIL (COMMON)</th>
        <th>PAC INPUT FAIL</th>
        <th>HIGH ROOM TEMP</th>
        <th>DG FAIL TO START</th>
        <th>FIRE ALARM</th>
        <th>UPS MAINS FAIL</th>

        <th>BATTERY LOW</th>
        <th>UPS RECTIFIER FAIL</th>
        <th>UPS BREAKER FAIL</th>
        <th>LOAD ON UPS BATTERY</th>
        <th>UPS LOW BATTERY</th>
        <th>INTELISPLIT INPUT FAIL</th>
        <th>UCS INPUT FAIL</th>
        <th>NODE DOWN</th>
        <th>MUX COMM FAIL</th>
        <th>PAC FAIL</th>
    </tr>

   <tr>
    <td><b>% Contribution</b></td>

    <td>' . ($dailyData['percentageBuckets']['PAC fail (Common Alarm)']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['PAC Input fail']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['High Room Temperature']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['DG Fail To Start']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['Fire Alarm']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['UPS Mains Fail']['2-12'] ?? 0) . '%</td>

    <td>' . ($dailyData['percentageBuckets']['Battery Voltage Low / LOW DC']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['UPS Rectifier Module Fail / UPS Inverter Fail']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['UPS Breaker / Fuse Fail']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['Load on UPS battery']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['UPS Low Battery']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['Intelisplit Input Fail']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['UCS Input fail']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['Node Down']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['MUX Communication Fail']['2-12'] ?? 0) . '%</td>
    <td>' . ($dailyData['percentageBuckets']['PAC fail']['2-12'] ?? 0) . '%</td>

    </tr>

    <tr>
        <td>2–12 mins</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC fail (Common Alarm)']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC Input fail']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['High Room Temperature']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['DG Fail To Start']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Fire Alarm']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Mains Fail']['2-12'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Battery Voltage Low / LOW DC']['2-12'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Rectifier Module Fail / UPS Inverter Fail']['2-12'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Breaker / Fuse Fail']['2-12'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Load on UPS battery']['2-12'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Low Battery']['2-12'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Intelisplit Input Fail']['2-12'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UCS Input fail']['2-12'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Node Down']['2-12'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['MUX Communication Fail']['2-12'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC fail']['2-12'] ?? 0).'</td>
    </tr>

    <tr>
        <td>12–30 mins</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC fail (Common Alarm)']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC Input fail']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['High Room Temperature']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['DG Fail To Start']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Fire Alarm']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Mains Fail']['12-30'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Battery Voltage Low / LOW DC']['12-30'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Rectifier Module Fail / UPS Inverter Fail']['12-30'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Breaker / Fuse Fail']['12-30'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Load on UPS battery']['12-30'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Low Battery']['12-30'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Intelisplit Input Fail']['12-30'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UCS Input fail']['12-30'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Node Down']['12-30'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['MUX Communication Fail']['12-30'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC fail']['12-30'] ?? 0).'</td>
    </tr>

    <tr>
        <td>30–60 mins</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC fail (Common Alarm)']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC Input fail']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['High Room Temperature']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['DG Fail To Start']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Fire Alarm']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Mains Fail']['30-60'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Battery Voltage Low / LOW DC']['30-60'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Rectifier Module Fail / UPS Inverter Fail']['30-60'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Breaker / Fuse Fail']['30-60'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Load on UPS battery']['30-60'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Low Battery']['30-60'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Intelisplit Input Fail']['30-60'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UCS Input fail']['30-60'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Node Down']['30-60'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['MUX Communication Fail']['30-60'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC fail']['30-60'] ?? 0).'</td>
    </tr>

    <tr>
        <td>60–180 mins</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC fail (Common Alarm)']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC Input fail']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['High Room Temperature']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['DG Fail To Start']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Fire Alarm']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Mains Fail']['60-180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Battery Voltage Low / LOW DC']['60-180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Rectifier Module Fail / UPS Inverter Fail']['60-180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Breaker / Fuse Fail']['60-180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Load on UPS battery']['60-180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Low Battery']['60-180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Intelisplit Input Fail']['60-180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UCS Input fail']['60-180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Node Down']['60-180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['MUX Communication Fail']['60-180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC fail']['60-180'] ?? 0).'</td>
    </tr>

    <tr>
        <td>>180 mins</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC fail (Common Alarm)']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC Input fail']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['High Room Temperature']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['DG Fail To Start']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Fire Alarm']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Mains Fail']['>180'] ?? 0) . '</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Battery Voltage Low / LOW DC']['>180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Rectifier Module Fail / UPS Inverter Fail']['>180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Breaker / Fuse Fail']['>180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Load on UPS battery']['>180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UPS Low Battery']['>180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Intelisplit Input Fail']['>180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['UCS Input fail']['>180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['Node Down']['>180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['MUX Communication Fail']['>180'] ?? 0).'</td>
        <td>' . ($dailyData['delayBucketsByAlarm']['PAC fail']['>180'] ?? 0).'</td>
    </tr>

</table>

                <p>
                    <br><br>Regards,<br>
                    CloudCatch MTX SmartDesk Team
                    <br>Note: This is a system-generated mail. Please do not reply.
                </p>
            </div>
        </body>
        </html>';

            $buildSummaryRowsXml = function ($periodLabel, $data) use ($reportLabels, $thresholdMinutesByAlarm) {
                $xml = '';
                foreach ($reportLabels as $alarmKey => $label) {
                    $xml .= '<Row>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($periodLabel, ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($label, ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($thresholdMinutesByAlarm[$alarmKey] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['breachCountByAlarm'][$alarmKey] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['totalCountByAlarm'][$alarmKey] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['delayBucketsByAlarm'][$alarmKey]['2-12'] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['delayBucketsByAlarm'][$alarmKey]['12-30'] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['delayBucketsByAlarm'][$alarmKey]['30-60'] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['delayBucketsByAlarm'][$alarmKey]['60-180'] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . ($data['delayBucketsByAlarm'][$alarmKey]['>180'] ?? 0) . '</Data></Cell>';
                    $xml .= '</Row>';
                }
                return $xml;
            };

            $buildDetailRowsXml = function ($periodLabel, $rows) {
                $xml = '';
                foreach ($rows as $row) {
                    $xml .= '<Row>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars($periodLabel, ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="Number">' . (int)($row['id'] ?? 0) . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['tt'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['domain'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['circle'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['alarm'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['nssid'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['site'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['MTX_ALARM_START_DATE'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['MTX_HPSM_TT_CREATION_DATE'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['ClosedTime'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['SITE_TYPE'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['Site_Name'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['IP_VENDOR'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['calc'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['hpstt_mttr'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['RCA'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['CREATED_AT'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['MTX_ALARM_END_DATE'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['dt_mttr'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '<Cell><Data ss:Type="String">' . htmlspecialchars((string)($row['sd_mttr'] ?? ''), ENT_XML1, 'UTF-8') . '</Data></Cell>';
                    $xml .= '</Row>';
                }
                return $xml;
            };

            $xlsContent = '<?xml version="1.0"?>';
            $xlsContent .= '<?mso-application progid="Excel.Sheet"?>';
            $xlsContent .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" ';
            $xlsContent .= 'xmlns:o="urn:schemas-microsoft-com:office:office" ';
            $xlsContent .= 'xmlns:x="urn:schemas-microsoft-com:office:excel" ';
            $xlsContent .= 'xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet" ';
            $xlsContent .= 'xmlns:html="http://www.w3.org/TR/REC-html40">';
            $xlsContent .= '<Worksheet ss:Name="Summary"><Table>';
            $xlsContent .= '<Row><Cell><Data ss:Type="String">Period</Data></Cell><Cell><Data ss:Type="String">Alarm</Data></Cell><Cell><Data ss:Type="String">Threshold (Min)</Data></Cell><Cell><Data ss:Type="String">Breach Count</Data></Cell><Cell><Data ss:Type="String">Total Alarm Count</Data></Cell><Cell><Data ss:Type="String">2-12</Data></Cell><Cell><Data ss:Type="String">12-30</Data></Cell><Cell><Data ss:Type="String">30-60</Data></Cell><Cell><Data ss:Type="String">60-180</Data></Cell><Cell><Data ss:Type="String">&gt;180</Data></Cell></Row>';
            $xlsContent .= $buildSummaryRowsXml('Yesterday (' . $yesterday . ')', $dailyData);
            $xlsContent .= $buildSummaryRowsXml('Last Month (' . $lastMonthStart . ' to ' . $lastMonthEnd . ')', $lastMonthData);
            $xlsContent .= '</Table></Worksheet>';

            $xlsContent .= '<Worksheet ss:Name="Sheet"><Table>';
            $xlsContent .= '<Row><Cell><Data ss:Type="String">Period</Data></Cell><Cell><Data ss:Type="String">ID</Data></Cell><Cell><Data ss:Type="String">MTX_HPSM_TT</Data></Cell><Cell><Data ss:Type="String">MTX_DOMAIN</Data></Cell><Cell><Data ss:Type="String">MTX_SPAN_CIR_NAME</Data></Cell><Cell><Data ss:Type="String">rca_name</Data></Cell><Cell><Data ss:Type="String">MTX_NSSID</Data></Cell><Cell><Data ss:Type="String">MTX_SITE_NAME</Data></Cell><Cell><Data ss:Type="String">DT Start time</Data></Cell><Cell><Data ss:Type="String">HPSM TT Start Time</Data></Cell><Cell><Data ss:Type="String">SD Closure time</Data></Cell><Cell><Data ss:Type="String">site_type</Data></Cell><Cell><Data ss:Type="String">Site_Name</Data></Cell><Cell><Data ss:Type="String">IP Vendor</Data></Cell><Cell><Data ss:Type="String">Threshold Time</Data></Cell><Cell><Data ss:Type="String">Display(HPSM creation time - Down Time)</Data></Cell><Cell><Data ss:Type="String">RCA SMS</Data></Cell><Cell><Data ss:Type="String">SD Creation Time</Data></Cell><Cell><Data ss:Type="String">DT End Time</Data></Cell><Cell><Data ss:Type="String">Display ( DT End time - DT Start Time)</Data></Cell><Cell><Data ss:Type="String">Display ( SD Creation Time - SD Closure Time)</Data></Cell></Row>';
            $xlsContent .= $buildDetailRowsXml('Yesterday (' . $yesterday . ')', $dailyData['breachRows']);
            $xlsContent .= $buildDetailRowsXml('Last Month (' . $lastMonthStart . ' to ' . $lastMonthEnd . ')', $lastMonthData['breachRows']);
            $xlsContent .= '</Table></Worksheet>';
            $xlsContent .= '</Workbook>';

            $csvDir = public_path('csvAttech');
            if (!is_dir($csvDir)) {
                @mkdir($csvDir, 0755, true);
            }

            $fileName = 'HPSM_TT_Delay_Report.xls';
            $filePath = $csvDir . DIRECTORY_SEPARATOR . $fileName;
            file_put_contents($filePath, $xlsContent);

            //$to = "pratyush.srivastava@vodafoneidea.com,pulin.mishra@cloudcatch.co,ankit.singh@cloudcatch.co,prakash.kumar@cloudcatch.co,roshan.gawade@cloudcatch.co,srinivasan.ramakrishnan@vodafoneidea.com,manish.m1@vodafoneidea.com,dhirendra.pratap1@vodafoneidea.com,SNOC-PUN-INM.INFRA@vodafoneidea.com,mahadev.shahane2@vodafoneidea.com,omkargovind.biradar48@vodafoneidea.com";
            //$to = "ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co";
            //$cc = "ankit.singh@cloudcatch.co,sneharajgure11@gmail.com";
            $to = "sneharajgure11@gmail.com,ankit.singh@cloudcatch.co,roshan.gawade@cloudcatch.co";
            $cc = "sneharajgure11@gmail.com";
            $subject = 'Daily NSS HPSM TT Delay Report ' . date('Y-m-d');
            $attachments = $fileName;


            // pass full file system path so remote SSH mail script can locate the file
            $response = CustomHelpers::sendMailWithFileAttachDailyAutoMail(
                $to,
                $cc,
                $subject,
                $mail_content,
                $attachments
            );
            sleep(3);
            echo  $mail_content;
        } catch (\Throwable $th) {
            \Log::error('Error in dailyAutoMail: ' . $th->getMessage(), [
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            return response()->json(['error' => $th->getMessage()], 500);
        }
    }



    //end
}

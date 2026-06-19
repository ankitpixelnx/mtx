<?php

namespace App\Http\Controllers\Api\OpenTT;

use App\Http\Controllers\Api\Common\CommonController;
use App\Http\Controllers\Controller;
use App\Models\Alarm\MTX_Alarm;
use App\Models\Alarm\ChildAlarms;
use App\Models\Esclation\Esclation;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Models\ErrorBucket\ErrorBucket;
use Illuminate\Support\Facades\Http;
use File;
use App\Traits\CommonTrait;
use DateTime;
use App\Http\Helpers\CustomHelpers;

class OpenTTController extends Controller
{
    use CommonTrait;
    public $P1P2_API_URL;

    public function __construct()
    {
        $this->commonController = new CommonController;
        ini_set("memory_limit", "-1");
        $this->P1P2_API_URL = config('constant.P1P2_API_URL');
    }

    public function getSingleTTDetails(Request $request, $hpsmTT = null)
    {


        $hpsmTT = $request->query('HPSMTT');


        $mtx_alarm = MTX_Alarm::where('MTX_HPSM_TT', $hpsmTT)->get();

        $data = [
            'mtx_alarm' => $mtx_alarm,

        ];


        return $this->commonController->response('success', 'All data fetch successfully !', $data, 200);
    }




    public function PostMTXHPSMData(Request $request)
    {

        $requestData = $request->json()->all();

        $jsonObj = json_encode($requestData, JSON_PRETTY_PRINT);
        $json = json_decode($jsonObj, true);

        log::channel('masterlog')->debug($json);

        $number = $json['number'] ?? '';
        $category = $json['category'] ?? '';
        $subcategory = $json['subcategory'] ?? '';
        $vendor = $json['vendor'];
        $issue_content = $json['issue_content'];
        $issue_content = strtolower($issue_content);
        $alarm_start_date_time = $json['downtime_start'];
        $subtype  = $json['subtype'] ?? '';
        $subtype = strtolower($subtype);
        $service_impact = $json['service_impact'] ?? '';

        // $timestamp = Carbon::now()->format('Y-m-d-H-i-s-v');
        // $timestamp = $number.'_'.$category.'_'.$subcategory.'_'.$timestamp;

        $timestamp = Carbon::now()->format('Y-m-d-H-i-s-v');

        $timestamp = $number . '_' . $category . '_' . $subcategory . '_' . $timestamp;



        // IMPORTANT FIX: stop folder creation

        $timestamp = str_replace('/', '_', $timestamp);
        $directoryPath = '';
        $filePath = '';
        $assignment = $json['assignment'] ?? '';



        $p1p2Subcategory = [
            'Huawei_2G', //RAN
            'Huawei_3G', //RAN
            'Huawei_4G', //RAN
            'Nokia_2G', //RAN
            'Nokia_3G', //RAN
            'Nokia_4G', //RAN
            'Nokia_5G', //RAN
            'Radio-2G', //RAN
            'Radio-3G', //RAN
            'Radio-4G', //RAN
            'Radio-5G', //RAN
            'SRAN',   //RAN
            'ZTE_2G', //RAN
            'ZTE_3G', //RAN
            'ZTE_4G', //RAN,
            'Huawei_RTN_Microwave', //MW
            'Ceragon_Microwave', //MW
            'Ericsson_Microwave', //MW
            'ZTE_Microwave', //MW
            'NEC_Microwave', //MW
            'Nokia_Microwave', //MW
            'ECI_Access', //Tx
            'Huawei_Access', //Tx
            'Ciena_Access', //Tx
            'Tejas_Access', //Tx
            'ZTE_Access', //Tx
            'Fibcom_Access', //Tx
            'ZTE_NLD_Network', //Tx
            'Huawei_NLD_DWDM', //Tx
            'Huawei_NLD_100G_DWDM', //Tx
            'Huawei_NLD_200G_DWDM', //Tx
            'Huawei_MDWDM', //Tx
            'Nokia_ICD', //Tx
            'Ciena_ICD', //Tx
            'Coriant_MDWDM', //Tx
            'Ciena_MDWDM', //TX
            'Huawei_ICD', //Tx
            'ECI_NLD_NGN', //TX
            'ZTE_NLD_Network', //TX
            'Ciena_NLD_DWDM', //TX
            'Coriant_ICD', //TX
            'ZTE_MDWDM', //TX
            'ZTE_ICD', //TX
            'CWW_MSP', //TX
            'CLOUD', //cloud
            'ETOPUP', //VAS
            'ROAMING', //VAS
            'ENABLERS', //VAS
            'MESSAGING', //VAS,
            'LBS', //VAS
            'ID_ECP', //VAS
            'ID_SDC', //VAS
            'ID_SMSR', //VAS
            'ID_SMSC', //VAS
            'SMSC_EC', //VAS
            'ID_TELEDNA_SMSR', //VAS
            'iEOCN', //VAS
            'UCC', //VAS
            'SMSC', //VAS
            'Roaming Suite', //VAS
            'Signaling Firewall', //VAS
            'CLI Spoofing', //VAS
            'IDEA_EricssonIN', //IN
            'IDEA_Ericsson', //IN
            'ERICSSONIN', //IN
            'Ericsson', //IN
            'Nokia', //Volte
            'Mavenir', //Volte
            'ORACLE_STP', //STP
            'ORACLE_DSR', //STP
            'Huawei_SPS', //STP
            'SGSN/MME',
            // 'Genband-SBC',//LD
            // 'HIR',//LD
            // 'HUA-OSS',//LD
            // 'HUAWEI-EWS',//LD
            // 'HUAWEI-IGWB',//STP
            // 'HUAWEI-MGW',//LD
            // 'HUAWEI-MGW-UMG8900',//LD
            // 'HUAWEI-MSOFTX',//LD
            // 'HUAWEI-NMS',//LD
            // 'HUAWEI-SOFTX',//LD
            // 'HUAWEI-SS',//STP
            // 'NNC',//LD
            // 'NOK-GCS',//LD
            // 'NOK-MGW',//LD
            // 'NOKIA SBC',//LD
            // 'NSN-MGW',//LD
            // 'NSN-SS',//LD
            // 'Oracle-SBC',//LD
            // 'PCU',//LD
            // 'RIBBON-DSC',//LD
            // 'RIBBON-HPE-Host server',//LD
            // 'RIBBON-PSX',//LD
            // 'RIBBON-RAMP',//LD
            'EIR', //UDR
            'HLR', //UDR
            'HSS', //UDR
            'NDS', //UDR
            'PGW', //UDR
            'NTHLR', //UDR
            'AMGW', //CSCORE
            'BC', //CSCORE
            'CDS', //CSCORE
            'EIR', //CSCORE
            'GCS', //CSCORE
            'GMSC', //CSCORE
            'HSS', //CSCORE
            'MGW', //CSCORE
            'MSS', //CSCORE
            'NDS', //CSCORE
            'NTHLR', //CSCORE
            'HLR', //CSCORE
            'PGW', //CSCORE
            'SBC', //CSCORE
            // 'INTERNET',//FLDS
            // 'MPLS',//FLDS
            // 'L2 VPN',//FLDS
            // 'L3 VPN',//FLDS
            // 'IPLC',//FLDS
            // 'NPLC',//FLDS
            // 'Bandwidth Connect',//FLDS
            'Major Event',
            // 'Coriant_DCI',//Hardware
            // 'Ciena_DCI',//Hardware
            'SIPT', //FLVS
            'PRI', //FLVS
            'Major Event', //IOTN
            'SNOC Events Related', //IOT

        ];

        if ((in_array($subcategory, ['NSS_Infra', 'BSS-Infra']))) {


            try {

                // if($category == 'BSS') {

                //     if (in_array($subtype, ['bsc', 'bsc_nokia', 'rnc', 'bts','enodeb','sran'])) {

                //         $directoryPath = public_path('MTXFEEDS');
                //     }else{
                //         $directoryPath = public_path('MTXFEEDSNOTREQUIRED');
                //     }
                // }else{

                //     $directoryPath = public_path('MTXFEEDS');
                // }

                $directoryPath = public_path('MTXFEEDS');
            } catch (\Throwable $th) {

                Log::channel('mtxinfra')->debug($th->getMessage());
            }
        } else {

            try {

                if (in_array($subcategory, $p1p2Subcategory) || in_array($category, ['CEN', 'CORE', 'LD'])) {

                    $directoryPath = public_path('P1P2FEEDS/' . $category);
                } elseif ($category === 'PKC' && $subcategory !== 'CLOUD') {

                    if (str_contains($assignment, 'SNOC L1 PKC')) {

                        // $directoryPath = $service_impact === 'SA' ? public_path('P1P2FEEDS/' . $category) : public_path('P1P2FEEDSNOTREQUIRED/' . $category);

                        $directoryPath = public_path('P1P2FEEDS/' . $category);
                    } else {
                        $directoryPath = public_path('P1P2FEEDSNOTREQUIRED/' . $category);
                    }
                } else {
                    $directoryPath = public_path('P1P2FEEDSNOTREQUIRED/' . $category);
                }
            } catch (\Throwable $th) {

                Log::channel('mtxinfra')->debug($th->getMessage());

                return response()->json([
                    'status' => 'failed',
                    'message' => $th->getMessage(),
                    'data' => [],
                ], 500);
            }
        }

        if (!file_exists($directoryPath)) {
            Log::channel('mtxinfra')->debug("Creating Directory: $directoryPath");
            mkdir($directoryPath, 0777, true);
        }


        $filePath = $directoryPath . '/' . $timestamp . '.json';
        $jsonArray = json_decode($jsonObj, true);

        if ($jsonArray !== null) {

            $jsonRcvdTime = date('Y-m-d H:i:s');
            $jsonArray['json_rcvd_time'] = $jsonRcvdTime;
            $modifiedJson = json_encode($jsonArray);

            if ($modifiedJson !== false) {

                if (file_put_contents($filePath, $modifiedJson) !== false) {

                    Log::channel('mtxinfra')->debug("===HPSMTT: {$number} ===Category: {$category} ===Subcategory: {$subcategory} ===JsonStatus: {$jsonRcvdTime}");

                    chmod($filePath, 0777);

                    Log::channel('mtxinfra')->debug("$category JSON created $number");

                    return response()->json([
                        'status' => 'success',
                        'message' => 'TT Created',
                        'data' => [],
                    ], 200);
                } else {

                    Log::channel('mtxinfra')->debug("===HPSMTT: {$number} ===Category: {$category} ===Subcategory: {$subcategory} ===JsonTime: JSON_NOT_CREATED");

                    return response()->json([
                        'status' => 'error',
                        'message' => 'Failed to store.',
                    ], 500);
                }
            } else {

                Log::channel('mtxinfra')->debug("===HPSMTT:{$number}===Category:{$category}===Subcategory:{$subcategory}===JsonStatus:JSON_ENCODING_ISSUE");

                return response()->json([
                    'status' => 'error',
                    'message' => 'JSON encoding failed.',
                ], 500);
            }
        } else {

            try {

                Log::channel('mtxinfra')->debug("===HPSMTT:{$number}===Category:{$category}===Subcategory:{$subcategory}===JsonStatus:JSON_INVALID_ISSUE");

                $invalidJsonPath = public_path('invalidjson/');
                if (!is_dir($invalidJsonPath)) {
                    mkdir($invalidJsonPath, 0777, true);
                }

                $invalidFilePath = $invalidJsonPath . $timestamp . '.json';
                file_put_contents($invalidFilePath, $jsonObj);
                chmod($invalidFilePath, 0777);
            } catch (\Throwable $th) {

                Log::channel('mtxinfra')->debug("===HPSMTT:{$number}===Category:{$category}===Subcategory:{$subcategory}===JsonStatus:500");

                Log::channel('mtxinfra')->debug($th->getMessage());

                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid JSON. File moved to invalidjson directory.',
                ], 500);
            }
        }
    }

    // public function PostMTXHPSMData(Request $request)
    // {

    //     $requestData = $request->json()->all();

    //     $jsonObj = json_encode($requestData, JSON_PRETTY_PRINT);
    //     $json = json_decode($jsonObj, true);

    //     $number = $json['number'] ?? '';
    //     $category = $json['category'] ?? '';
    //     $subcategory = $json['subcategory'] ?? '';
    //     $vendor = $json['vendor'];
    //     $issue_content = strtolower($json['issue_content']);
    //     $alarm_start_date_time = $json['downtime_start'];
    //     $subtype  = strtolower($json['subtype'] ?? '');
    //     $service_impact = $json['service_impact'] ?? '';
    //     $assignment = $json['assignment'] ?? '';

    //     $timestamp = Carbon::now()->format('Y-m-d-H-i-s-v');
    //     $timestamp = $number . '_' . $category . '_' . $subcategory . '_' . $timestamp;

    //     // IMPORTANT FIX: stop folder creation
    //     $timestamp = str_replace('/', '_', $timestamp);

    //     $p1p2Subcategory = [
    //         'Huawei_2G',
    //         'Huawei_3G',
    //         'Huawei_4G',
    //         'Nokia_2G',
    //         'Nokia_3G',
    //         'Nokia_4G',
    //         'Nokia_5G',
    //         'Radio-2G',
    //         'Radio-3G',
    //         'Radio-4G',
    //         'Radio-5G',
    //         'SRAN',
    //         'ZTE_2G',
    //         'ZTE_3G',
    //         'ZTE_4G',
    //         'Huawei_RTN_Microwave',
    //         'Ceragon_Microwave',
    //         'Ericsson_Microwave',
    //         'ZTE_Microwave',
    //         'NEC_Microwave',
    //         'Nokia_Microwave',
    //         'ECI_Access',
    //         'Huawei_Access',
    //         'Ciena_Access',
    //         'Tejas_Access',
    //         'ZTE_Access',
    //         'Fibcom_Access',
    //         'ZTE_NLD_Network',
    //         'Huawei_NLD_DWDM',
    //         'Huawei_NLD_100G_DWDM',
    //         'Huawei_NLD_200G_DWDM',
    //         'Huawei_MDWDM',
    //         'Nokia_ICD',
    //         'Ciena_ICD',
    //         'Coriant_MDWDM',
    //         'Ciena_MDWDM',
    //         'Huawei_ICD',
    //         'ECI_NLD_NGN',
    //         'ZTE_NLD_Network',
    //         'Ciena_NLD_DWDM',
    //         'Coriant_ICD',
    //         'ZTE_MDWDM',
    //         'ZTE_ICD',
    //         'CWW_MSP',
    //         'CLOUD',
    //         'ETOPUP',
    //         'ROAMING',
    //         'ENABLERS',
    //         'MESSAGING',
    //         'LBS',
    //         'ID_ECP',
    //         'ID_SDC',
    //         'ID_SMSR',
    //         'ID_SMSC',
    //         'SMSC_EC',
    //         'ID_TELEDNA_SMSR',
    //         'iEOCN',
    //         'UCC',
    //         'SMSC',
    //         'Roaming Suite',
    //         'Signaling Firewall',
    //         'CLI Spoofing',
    //         'IDEA_EricssonIN',
    //         'IDEA_Ericsson',
    //         'ERICSSONIN',
    //         'Ericsson',
    //         'Nokia',
    //         'Mavenir',
    //         'ORACLE_STP',
    //         'ORACLE_DSR',
    //         'Huawei_SPS',
    //         'SGSN/MME',
    //         'EIR',
    //         'HLR',
    //         'HSS',
    //         'NDS',
    //         'PGW',
    //         'NTHLR',
    //         'AMGW',
    //         'BC',
    //         'CDS',
    //         'EIR',
    //         'GCS',
    //         'GMSC',
    //         'HSS',
    //         'MGW',
    //         'MSS',
    //         'NDS',
    //         'NTHLR',
    //         'HLR',
    //         'PGW',
    //         'SBC',
    //         'Major Event',
    //         'SIPT',
    //         'PRI',
    //         'Major Event',
    //         'SNOC Events Related'
    //     ];

    //     if ((in_array($subcategory, ['NSS_Infra', 'BSS-Infra']))) {
    //         $directoryPath = public_path('MTXFEEDS');
    //     } else {

    //         if (in_array($subcategory, $p1p2Subcategory) || in_array($category, ['CEN', 'CORE', 'LD'])) {

    //             $directoryPath = public_path('P1P2FEEDS/' . $category);
    //         } elseif ($category === 'PKC' && $subcategory !== 'CLOUD') {

    //             if (str_contains($assignment, 'SNOC L1 PKC')) {
    //                 $directoryPath = public_path('P1P2FEEDS/' . $category);
    //             } else {
    //                 $directoryPath = public_path('P1P2FEEDSNOTREQUIRED/' . $category);
    //             }
    //         } else {
    //             $directoryPath = public_path('P1P2FEEDSNOTREQUIRED/' . $category);
    //         }
    //     }

    //     if (!file_exists($directoryPath)) {
    //         mkdir($directoryPath, 0777, true);
    //     }

    //     $filePath = $directoryPath . '/' . $timestamp . '.json';

    //     $jsonArray = json_decode($jsonObj, true);

    //     if ($jsonArray !== null) {

    //         $jsonRcvdTime = date('Y-m-d H:i:s');
    //         $jsonArray['json_rcvd_time'] = $jsonRcvdTime;
    //         $modifiedJson = json_encode($jsonArray);

    //         if ($modifiedJson !== false) {

    //             if (file_put_contents($filePath, $modifiedJson) !== false) {

    //                 chmod($filePath, 0777);

    //                 return response()->json([
    //                     'status' => 'success',
    //                     'message' => 'TT Created',
    //                 ], 200);
    //             }

    //             return response()->json([
    //                 'status' => 'error',
    //                 'message' => 'Failed to store.'
    //             ], 500);
    //         }

    //         return response()->json([
    //             'status' => 'error',
    //             'message' => 'JSON encoding failed.'
    //         ], 500);
    //     }

    //     $invalidJsonPath = public_path('invalidjson/');
    //     if (!is_dir($invalidJsonPath)) {
    //         mkdir($invalidJsonPath, 0777, true);
    //     }

    //     $invalidFilePath = $invalidJsonPath . $timestamp . '.json';
    //     file_put_contents($invalidFilePath, $jsonObj);
    //     chmod($invalidFilePath, 0777);

    //     return response()->json([
    //         'status' => 'error',
    //         'message' => 'Invalid JSON stored.'
    //     ], 500);
    // }



    public function readJSON(Request $request)
    {

        Log::channel('mtxinfra')->debug('====MTXInfra Read JSON Function Fire======');

        try {


            $filePath = '';
            $files = File::files(public_path('MTXFEEDS'));
            $iterator = 1;
            $twoDaysAgo = Carbon::now()->subDays(2);


            foreach ($files as $file) {

                $filePath = $file->getPathname();

                if (!file_exists($filePath)) {
                    Log::channel('mtxinfra')->debug("FILE NOT FOUND, SKIPPED: {$filePath}");
                    continue;
                }

                $fileContents = file_get_contents($filePath);
                $sourceFilePath = $filePath;

                $destinationSuccessFolder = public_path('FeedResults/');

                if (!file_exists($destinationSuccessFolder)) {
                    mkdir($destinationSuccessFolder, 0777, true);
                }

                $request = json_decode($fileContents, true);


                if (json_last_error() !== JSON_ERROR_NONE) {
                    Log::channel('mtxinfra')->debug("INVALID JSON, SKIPPED: {$filePath}");
                    continue;
                }


                $feedDate = null;
                try {
                    if (!empty($request['json_rcvd_time'])) {
                        $feedDate = Carbon::parse($request['json_rcvd_time']);
                    } elseif (!empty($request['open_time'])) {
                        $feedDate = Carbon::parse($request['open_time']);
                    }
                } catch (\Exception $e) {
                    Log::channel('mtxinfra')->debug("INVALID DATE IN JSON, SKIPPED DATE CHECK: {$filePath}");
                }

                if ($feedDate !== null && $feedDate->lt($twoDaysAgo)) {
                    unlink($filePath);
                    Log::channel('mtxinfra')->debug("DELETED OLD jsoN (>2 DAYS): {$filePath}, feed date: {$feedDate}");
                    continue;
                }



                $number = $request['number'] ?? '';
                $category = $request['category'] ?? '';
                $open_time = $request['open_time'] ?? null;
                $priority_code = $request['priority_code'] ?? null;
                $severity = $request['severity'] ?? null;
                $assignment = $request['assignment'] ?? null;
                $status = $request['status'] ?? null;
                $vendor = $request['vendor'] ?? null;
                $cause_code = $request['cause_code'] ?? null;
                $resolution_code = $request['resolution_code'] ?? null;
                $logical_name = $request['logical_name'] ?? null;
                $resolution = $request['resolution'] ?? null;
                $affected = $request['affected'] ?? null;
                $downtime_start = $request['downtime_start'] ?? null;
                $json_rcvd_time = $request['json_rcvd_time'] ?? null;
                $update_action = $request['update_action'] ?? null;
                $count = $request['count'] ?? 0;
                $parent = $request['parent'] ?? null;
                $domain = $request['domain'] ?? null;
                $closing_comments = $request['closing_comments'] ?? null;
                $cs_code = $request['cs_code'] ?? null;
                $start_time = $request['start_time'] ?? null;
                $brief_description = $request['brief_description'] ?? null;
                $problem_status = $request['problem_status'] ?? null;
                $current_phase = $request['current_phase'] ?? null;
                $subcategory = $request['subcategory'] ?? null;
                $problem_type = $request['problem_type'] ?? null;
                $circle_name = $request['location_full_name'] ?? null;
                $ci = $request['ci'] ?? null;
                $affected_item = $request['affected_item'] ?? null;
                $service_impact = $request['service_impact'] ?? '';
                $alarm_id  = $request['alarm_id'] ?? null;
                $affected_object = $request['affected_object'] ?? null;
                $relate_child = $request['relate_child'] ?? null;
                $child_incidents = $request['child_incidents'] ?? null;
                $child_ci = $request['child_ci'] ?? null;
                $disassociated_childs = $request['disassociated_childs'] ?? null;
                $unlink_child = $request['unlink_child'] ?? null;
                $first_resolve_rfo_time = $request['first_resolve_rfo_time'] ?? null;
                $actual_rfo_time = $request['actual_rfo_time'] ?? null;
                $rca_name = $request['rca_name'] ?? null;
                $assignment_type = $request['assignment_type'] ?? null;
                $boo_vendor = $request['boo_vendor'] ?? null;
                $rca_sms = $request['rca_sms'] ?? null;
                $specific_problem = $request['specific_problem'] ?? null;
                $impact_sms = $request['impact_sms'] ?? null;
                $secondary_assignment_group = $request['secondary_assignment_group'] ?? null;
                $issue_content = $request['issue_content'] ?? null;
                $remarks_sms = $request['remarks_sms'] ?? null;
                $initial_impact = $request['initial_impact'] ?? null;
                $related_logical_name = $request['related_logical_name'] ?? null;
                $room = $request['room'] ?? null;
                $floor = $request['floor'] ?? null;
                $layer_rate = $request['floor'] ?? null;
                $route_owner = $request['route_owner'] ?? null;
                $ticket_owner = $request['ticket_owner'] ?? null;
                $zone = $request['zone'] ?? null;
                $region = $request['region'] ?? null;
                $subtype = $request['subtype'] ?? null;
                $site = $request['site'] ?? null;
                $incident_update = $request['incident_update'] ?? null;
                $opened_by = $request['opened_by'] ?? null;
                $updated_by = $request['updated_by'] ?? null;
                $related_ci_name = $request['related_ci_name'] ?? null;
                $resolved_time = $request['resolved_time'] ?? null;
                $prev_update_time = $request['prev_update_time'] ?? null;
                $downtime_end = $request['downtime_end'] ?? null;
                $record_update_time = $request['record_update_time'] ?? null;
                $MTX_NSSID = $request['nss_id'] ?? null;


                $category = strtolower($category);
                $subcategory = strtolower($subcategory);
                $subtype = strtolower($subtype);
                $status = strtolower($status);
                $problem_status = strtolower($problem_status);

                $message = '';

                $priority_by_p = '';
                if (strpos($priority_code, 'P1') !== false) {
                    $priority_by_p = 'P1';
                } elseif (strpos($priority_code, 'P2') !== false) {
                    $priority_by_p = 'P2';
                } elseif (strpos($priority_code, 'P3') !== false) {
                    $priority_by_p = 'P3';
                } elseif (strpos($priority_code, 'P4') !== false) {
                    $priority_by_p = 'P4';
                } elseif (strpos($priority_code, 'P5') !== false) {
                    $priority_by_p = 'P5';
                }

                if ($rca_name == 'EXTERNAL ALARM') {
                    $rca_name = $impact_sms;
                }


                $closed_status_array = array('closed', 'resolved', 'close', 'resolve');
                $open_status_array = array('sec assign', 'open', 'assign');

                $res_closure = false;

                $resolution_mtx = 'Auto Resolved';
                $resolution_bss = 'AUTO CLOSED';


                switch ($category) {
                    case 'bss':
                        $domain = 'BSS';
                        break;

                    case 'nss':
                        $domain = 'MTX';
                        break;
                    default:
                        $domain = "{$category}";
                        break;
                }


                if (strpos($resolution, $resolution_mtx) !== false || strpos($resolution, $resolution_bss) !== false) {

                    $res_closure = true;

                    Log::channel('mtxinfra')->debug("RESOLUTION TEXT + HPSM TT " . $resolution . " + " . $number);
                }

                $issue_content = strtolower($issue_content);



                /***************** NSS TT Creation*******************/


                try {

                    //Filter-1
                    if ($category == "nss") { // Filter-1 i.e. Category

                        Log::channel('mtxinfra')->debug("====NSS Filter1 i.e Category: NSS, HPSMTT: {$number}");

                        // Filter-2 
                        if (str_contains($issue_content, "external alarm") || $subcategory == "nss_infra") {

                            Log::channel('mtxinfra')->debug("====NSS Filter2,  HPSMTT: {$number}");


                            //Filter-3
                            if (
                                !str_contains(strtolower($rca_name), 'mains') &&
                                !str_contains(strtolower($rca_name), 'rectifier') &&
                                !str_contains(strtolower($rca_name), 'dg1 on load') &&
                                !str_contains(strtolower($rca_name), 'load on dg') &&
                                !str_contains(strtolower($rca_name), 'dg2 on load') &&
                                !str_contains(strtolower($rca_name), 'test')

                            ) {

                                Log::channel('mtxinfra')->debug("====NSS Filter3, ==== HPSMTT: {$number}");

                                $ifExists = MTX_Alarm::where('MTX_HPSM_TT', $number)->first();
                                $alarm = new MTX_Alarm;

                                if (strtolower($vendor) == 'vertive') {

                                    $rca_name = $problem_type;
                                }

                                if ($ifExists) {

                                    Log::channel('mtxinfra')->debug("ACTION: UPDATE, HPSMTT: {$number}, CATEGORY: {$category}, VENDOR: {$vendor}, STATUS: {$status}, RESOLUTION: {$resolution}, Issue_Content: {$issue_content}");


                                    if (in_array($status, $closed_status_array) || in_array($problem_status, $closed_status_array) || $res_closure || in_array($status, $open_status_array)) {


                                        $result = $this->updateHpsmAutoTT($filePath, $ifExists, $downtime_start, $downtime_end, $prev_update_time, $resolved_time, $incident_update, $impact_sms, $boo_vendor, $status, $rca_name, $category, $subcategory, $zone, $circle_name, $site, $open_time, $brief_description, $number, $logical_name, $problem_status, $secondary_assignment_group, $record_update_time, $MTX_NSSID);

                                        if ($result) {

                                            $this->sendMailForTTStatus($priority_code, $secondary_assignment_group, $subtype, $zone, $number, $circle_name, $open_time, $priority_code, $vendor, '', $specific_problem, $logical_name, $MTX_NSSID ?? null, $domain, $status, $category, $brief_description, $downtime_start, $subcategory);
                                        }
                                    }
                                } else {

                                    Log::channel('mtxinfra')->debug("ACTION: CREATION, HPSMTT: {$number}, CATEGORY: {$category}, VENDOR: {$vendor}, STATUS: {$status}, RESOLUTION: {$resolution}, Issue_Content: {$issue_content}");

                                    if (in_array($status, $open_status_array) || in_array($problem_status, $open_status_array)) {

                                        $rca_name = $problem_type;

                                        $result = $this->createHpsmAutoTT($destinationSuccessFolder, $filePath, $res_closure, $number, $open_time, $downtime_start, $vendor, $circle_name, $zone, $region, $domain, $site, $priority_code, $alarm_id, $logical_name, $specific_problem, $brief_description, $service_impact, $initial_impact, $update_action, $impact_sms, $prev_update_time, $downtime_end, $resolved_time, $closing_comments, $affected_item, $category, $rca_sms, $rca_name, $resolution, $issue_content, $remarks_sms, $subcategory, $problem_type, $severity, $opened_by, $updated_by, $priority_by_p, $subtype, $json_rcvd_time, $boo_vendor, $secondary_assignment_group, $record_update_time, $MTX_NSSID);
                                    } else {

                                        $remark = "TT Not exists in DB and comes with Status: {$status}";

                                        $this->FileBasedErrorBucket($number, $open_time, $downtime_end, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark, $MTX_NSSID);
                                    }
                                }
                            } else { // Error Log

                                Log::channel('mtxinfra')->debug("====NSS Filter3 ELSE ==== HPSMTT: {$number}");

                                $remark = 'MAINS Fail,LOAD ON DG &  RECTIFIER FAIL Alarm is excluded!';

                                $this->FileBasedErrorBucket($number, $open_time, $downtime_end, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark, $MTX_NSSID);
                            }
                        } else { // Error Log


                            $remark = 'Prime Filter(External Alarm) is not Found!';
                            $this->FileBasedErrorBucket($number, $open_time, $downtime_end, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark, $MTX_NSSID);
                        }
                    }
                } catch (\Throwable $th) {

                    Log::channel('mtxinfra')->debug("NSS TT CREATION ERROR" . $th->getMessage());
                }



                /*.............. BSS TT Creation........................*/
                /*try{

                    $result = false;

                    if($category == "bss"){

                        if($subcategory == "bss-infra"){

                            $ifExists = MTX_Alarm::where('MTX_HPSM_TT', $number)->first();
                           
                            if(in_array($subtype,['bsc','bsc_nokia','rnc','bts','enodeb','sran'])){

                                if($ifExists) {

                                    $result = $this->updateHpsmAutoTT($filePath, $ifExists, $downtime_start, $downtime_end, $prev_update_time, $resolved_time, $incident_update,$impact_sms,$boo_vendor,$status,$rca_name,$category,$subcategory,$zone,$circle_name,$site,$open_time,$brief_description,$number,$logical_name,$problem_status,$secondary_assignment_group,$record_update_time,$MTX_NSSID);


                                    if($result){

                                        $this->sendMailForTTStatus($priority_code, $secondary_assignment_group, $subtype, $zone, $number, $circle_name, $open_time, $priority_code, $vendor, '', $specific_problem, $logical_name, $MTX_NSSID ?? null, $domain, $status,$category,$brief_description,$downtime_start,$subcategory);

                                        $this->liveUpdateRecord($number,$status,$category,$subcategory,$subtype,'close');

                                    }
                                   
                                }else{

                                    if(in_array($status, $open_status_array) || in_array($problem_status, $open_status_array)) {

                                        if ($subtype == 'bts' || $subtype == 'enodeb' || $subtype=='sran') { 

                                            $BSS_BTS_ALARM = Esclation::where('NSS_ID', $MTX_NSSID)->first();

                                            if ($BSS_BTS_ALARM !== null) {

                                                Log::channel('mtxinfra')->debug("BTS ALARM Created for NSSID :{$MTX_NSSID}");

                                                $result = $this->createHpsmAutoTT($destinationSuccessFolder, $filePath, $res_closure, $number, $open_time, $downtime_start, $vendor, $circle_name, $zone, $region, $domain, $site, $priority_code, $alarm_id, $logical_name, $specific_problem, $brief_description, $service_impact, $initial_impact, $update_action, $impact_sms, $prev_update_time, $downtime_end, $resolved_time, $closing_comments, $affected_item, $category, $rca_sms, $rca_name, $resolution, $issue_content, $remarks_sms, $subcategory, $problem_type, $severity, $opened_by, $updated_by, $priority_by_p,$subtype, $json_rcvd_time,$boo_vendor,$secondary_assignment_group,$record_update_time,$MTX_NSSID);

                                            }else{

                                                $remark = 'NSSID does not exist in EM';

                                                Log::channel('mtxinfra')->debug("NSSID: {$MTX_NSSID} does not exist in EM");
                                                
                                                $this->FileBasedErrorBucket($number, $open_time, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark,$MTX_NSSID);
                                            }
                                        }else{

                                            $result=$this->createHpsmAutoTT($destinationSuccessFolder, $filePath, $res_closure, $number, $open_time, $downtime_start, $vendor, $circle_name, $zone, $region, $domain, $site, $priority_code, $alarm_id, $logical_name, $specific_problem, $brief_description, $service_impact, $initial_impact, $update_action, $impact_sms, $prev_update_time, $downtime_end, $resolved_time, $closing_comments, $affected_item, $category, $rca_sms, $rca_name, $resolution, $issue_content, $remarks_sms, $subcategory, $problem_type, $severity, $opened_by, $updated_by, $priority_by_p,$subtype, $json_rcvd_time,$boo_vendor,$secondary_assignment_group,$record_update_time,$MTX_NSSID);

                                        }        

                                        if($result){

                                            $this->sendMailForTTStatus($priority_code, $secondary_assignment_group, $subtype, $zone, $number, $circle_name, $open_time, $priority_code, $vendor, '', $specific_problem, $logical_name, $MTX_NSSID ?? null, $domain, $status,$category,$brief_description,$downtime_start,$subcategory);
                                            
                                            $this->liveUpdateRecord($number,$status,$category,$subcategory,$subtype,'open');

                                        }

                                    }else{

                                        $remark = "TT Not exists in DB and comes with Status: {$status}";
                                        $this->FileBasedErrorBucket($number, $open_time, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark,$MTX_NSSID);

                                    }
                                }
                            }else{

                                $remark = "Subtype ({$subtype}) not accepted";

                                Log::channel('mtxinfra')->debug("BSS TT Subtype: {$subtype} not accepted");

                                $this->FileBasedErrorBucket($number, $open_time, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark,$MTX_NSSID);

                                if (file_exists($filePath)) {

                                    unlink($filePath);
                                }
                            }
                        }else{


                            $remark = "SubCategory ({$subcategory}) not accepted";

                            Log::channel('mtxinfra')->debug("BSS TT Subcategory: {$subcategory} not accepted");

                            $this->FileBasedErrorBucket($number, $open_time, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark,$MTX_NSSID);

                            if (file_exists($filePath)) {

                                unlink($filePath);
                            }

                        }
                    }

                }catch(\Throwable $th){
                    
                    Log::channel('mtxinfra')->debug("BSS TT CREATION ERROR".$th->getMessage());
                    
                }*/


                try {

                    $result = false;

                    if ($category == "bss" && $subcategory == "bss-infra") {

                        $ifExists = MTX_Alarm::where('MTX_HPSM_TT', $number)->first();

                        if ($ifExists) {

                            $result = $this->updateHpsmAutoTT($filePath, $ifExists, $downtime_start, $downtime_end, $prev_update_time, $resolved_time, $incident_update, $impact_sms, $boo_vendor, $status, $rca_name, $category, $subcategory, $zone, $circle_name, $site, $open_time, $brief_description, $number, $logical_name, $problem_status, $secondary_assignment_group, $record_update_time, $MTX_NSSID);

                            if ($result) {

                                $this->sendMailForTTStatus($priority_code, $secondary_assignment_group, $subtype, $zone, $number, $circle_name, $open_time, $priority_code, $vendor, '', $specific_problem, $logical_name, $MTX_NSSID ?? null, $domain, $status, $category, $brief_description, $downtime_start, $subcategory);
                            }
                        } else {


                            if (in_array($status, $open_status_array) || in_array($problem_status, $open_status_array)) {

                                if (in_array($subtype, ['bsc', 'bsc_nokia', 'rnc'])) {

                                    Log::channel('mtxinfra')->debug("Subtype {$subtype} allowed without EM check for NSSID: {$MTX_NSSID}");

                                    $result = $this->createHpsmAutoTT(
                                        $destinationSuccessFolder,
                                        $filePath,
                                        $res_closure,
                                        $number,
                                        $open_time,
                                        $downtime_start,
                                        $vendor,
                                        $circle_name,
                                        $zone,
                                        $region,
                                        $domain,
                                        $site,
                                        $priority_code,
                                        $alarm_id,
                                        $logical_name,
                                        $specific_problem,
                                        $brief_description,
                                        $service_impact,
                                        $initial_impact,
                                        $update_action,
                                        $impact_sms,
                                        $prev_update_time,
                                        $downtime_end,
                                        $resolved_time,
                                        $closing_comments,
                                        $affected_item,
                                        $category,
                                        $rca_sms,
                                        $rca_name,
                                        $resolution,
                                        $issue_content,
                                        $remarks_sms,
                                        $subcategory,
                                        $problem_type,
                                        $severity,
                                        $opened_by,
                                        $updated_by,
                                        $priority_by_p,
                                        $subtype,
                                        $json_rcvd_time,
                                        $boo_vendor,
                                        $secondary_assignment_group,
                                        $record_update_time,
                                        $MTX_NSSID
                                    );
                                } else {

                                    $BSS_BTS_ALARM = Esclation::where('NSS_ID', $MTX_NSSID)->first();

                                    if ($BSS_BTS_ALARM !== null) {

                                        Log::channel('mtxinfra')->debug("BTS ALARM Created for NSSID :{$MTX_NSSID}");

                                        $result = $this->createHpsmAutoTT(
                                            $destinationSuccessFolder,
                                            $filePath,
                                            $res_closure,
                                            $number,
                                            $open_time,
                                            $downtime_start,
                                            $vendor,
                                            $circle_name,
                                            $zone,
                                            $region,
                                            $domain,
                                            $site,
                                            $priority_code,
                                            $alarm_id,
                                            $logical_name,
                                            $specific_problem,
                                            $brief_description,
                                            $service_impact,
                                            $initial_impact,
                                            $update_action,
                                            $impact_sms,
                                            $prev_update_time,
                                            $downtime_end,
                                            $resolved_time,
                                            $closing_comments,
                                            $affected_item,
                                            $category,
                                            $rca_sms,
                                            $rca_name,
                                            $resolution,
                                            $issue_content,
                                            $remarks_sms,
                                            $subcategory,
                                            $problem_type,
                                            $severity,
                                            $opened_by,
                                            $updated_by,
                                            $priority_by_p,
                                            $subtype,
                                            $json_rcvd_time,
                                            $boo_vendor,
                                            $secondary_assignment_group,
                                            $record_update_time,
                                            $MTX_NSSID
                                        );
                                    } else {

                                        $remark = 'NSSID does not exist in EM';

                                        Log::channel('mtxinfra')->debug("NSSID: {$MTX_NSSID} does not exist in EM");

                                        $this->FileBasedErrorBucket(
                                            $number,
                                            $open_time,
                                            $downtime_end,
                                            $downtime_start,
                                            $vendor,
                                            $circle_name,
                                            $logical_name,
                                            $category,
                                            $subcategory,
                                            $subtype,
                                            $priority_code,
                                            $rca_name,
                                            $resolution,
                                            $issue_content,
                                            $filePath,
                                            $remark,
                                            $MTX_NSSID
                                        );
                                    }
                                }

                                if ($result) {

                                    $this->sendMailForTTStatus(
                                        $priority_code,
                                        $secondary_assignment_group,
                                        $subtype,
                                        $zone,
                                        $number,
                                        $circle_name,
                                        $open_time,
                                        $priority_code,
                                        $vendor,
                                        '',
                                        $specific_problem,
                                        $logical_name,
                                        $MTX_NSSID ?? null,
                                        $domain,
                                        $status,
                                        $category,
                                        $brief_description,
                                        $downtime_start,
                                        $subcategory
                                    );
                                }
                            } else {
                                $remark = "TT Not exists in DB and comes with Status: {$status}";
                                $this->FileBasedErrorBucket(
                                    $number,
                                    $open_time,
                                    $downtime_end,
                                    $downtime_start,
                                    $vendor,
                                    $circle_name,
                                    $logical_name,
                                    $category,
                                    $subcategory,
                                    $subtype,
                                    $priority_code,
                                    $rca_name,
                                    $resolution,
                                    $issue_content,
                                    $filePath,
                                    $remark,
                                    $MTX_NSSID
                                );
                            }
                        }
                    } else {

                        $remark = "SubCategory ({$subcategory}) not accepted";

                        Log::channel('mtxinfra')->debug("BSS TT Subcategory: {$subcategory} not accepted");

                        $this->FileBasedErrorBucket($number, $open_time, $downtime_end, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark, $MTX_NSSID);

                        if (file_exists($filePath)) {
                            unlink($filePath);
                        }
                    }
                } catch (\Throwable $th) {
                    Log::channel('mtxinfra')->debug("BSS TT CREATION ERROR === " . $th->getMessage());
                }

                echo "Current iterator======" . $iterator++ . " File Path : " . $filePath . "<br>";
            }
        } catch (\Throwable $th) {

            Log::channel('mtxinfra')->debug("Read JSON Catch Block Error>>>>>>>>>>>>>");

            Log::channel('mtxinfra')->debug($th->getMessage());
        }
    }



    public function updateHpsmAutoTT($filePath, $ifExists, $downtime_start, $downtime_end, $prev_update_time, $resolved_time, $incident_update, $impact_sms, $boo_vendor, $status, $rca_name, $category, $subcategory, $zone, $circle_name, $site, $open_time, $brief_description, $number, $logical_name, $problem_status, $secondary_assignment_group, $record_update_time, $MTX_NSSID)
    {


        $status = strtolower($status);
        $problem_status = strtolower($problem_status);

        if ($status == "closed" || $problem_status == "resolved" || $problem_status == "closed") {

            Log::channel('mtxinfra')->debug("==========Update Filter 3 problem_status.........===========" . $problem_status);

            $ifExists->CURRENT_STATUS = 'CLOSE';
            $ifExists->STATUS = 'CLOSE';
            $ifExists->CloudCatch_TT_Status = 'CLOSE';
            $ifExists->ClosedTime = date('Y-m-d H:i:s');
        }

        if ($status == 'open' && $problem_status == "resolved") {

            Log::channel('mtxinfra')->debug("==========Update Filter 4 status===========" . $status);


            $ifExists->CURRENT_STATUS = 'CLOSE';
            $ifExists->STATUS = 'CLOSE';
            $ifExists->CloudCatch_TT_Status = 'CLOSE';
            $ifExists->ClosedTime = date('Y-m-d H:i:s');
        }

        if ($status == 'open' && $problem_status == "sec assign") {

            Log::channel('mtxinfra')->debug("==========Update Filter 5 Inside IF===== status===========" . $status);

            $ifExists->CURRENT_STATUS = 'OPEN';
            $ifExists->STATUS = 'OPEN';
            $ifExists->CloudCatch_TT_Status = 'OPEN';
        }

        $ifExists->IP_VENDOR = $boo_vendor;

        $timeDifference = '';
        $downtime_end_date = '';
        if (isset($downtime_end)) {

            $downtime_end_date = date('Y-m-d H:i:s', strtotime($downtime_end));
            $downtime_end_time = date('H:i:s', strtotime($downtime_end));
            $ifExists->MTX_ALARM_END_DATE = $downtime_end_date;
            $ifExists->MTX_ALARM_END_TIME = $downtime_end_time;

            // Calculate the difference in hours between the current time and downtime end

            try {

                $currentDateTime = new DateTime();
                $downtimeEndDateTime = new DateTime($downtime_end_date);
                $timeDifference = $currentDateTime->diff($downtimeEndDateTime)->h + ($currentDateTime->diff($downtimeEndDateTime)->days * 24);

                Log::channel('mtxinfra')->debug("...................DownTime End Date/Time----------------------{$timeDifference}");
            } catch (\Throwable $th) {

                Log::channel('mtxinfra')->debug("================================================DOWNTIME ERROR BLOCK======================================================");
                Log::channel('mtxinfra')->debug($th->getMessage());
            }
        }

        if (isset($record_update_time)) {

            $record_update_time = date('Y-m-d H:i:s', strtotime($record_update_time));
            $ifExists->record_update_time = $record_update_time;
        }


        if (isset($prev_update_time)) {

            $updated_date = date('Y-m-d H:i:s', strtotime($prev_update_time));
            $updated_time = date('H:i:s', strtotime($prev_update_time));
            $ifExists->MTX_EVENT_UPDATE_DATE = $updated_date;
            $ifExists->MTX_EVENT_UPDATE_TIME = $updated_time;
        }


        if (isset($resolved_time)) {

            $resolved_date = date('Y-m-d H:i:s', strtotime($resolved_time));
            $resolved_time = date('H:i:s', strtotime($resolved_time));
            $ifExists->Issue_Resolved_Date = $resolved_date;
            $ifExists->Issue_Resolved_Time = $resolved_time;
        }


        $MTX_MTTR = '';
        $downtime_start_w = date('Y-m-d H:i:s', strtotime($downtime_start));
        $open_time = date('Y-m-d H:i:s', strtotime($open_time));

        if (isset($downtime_start) && isset($downtime_end)) {

            $startTime = Carbon::parse($downtime_start);
            $endTime = Carbon::parse($downtime_end);

            $totalDuration = $startTime->diff($endTime)->format('%H:%I:%S');
            $MTX_MTTR = $totalDuration;
            $ifExists->MTX_MTTR = $MTX_MTTR;
        }


        $ifExists->MTX_INCIDENT_UPDATE = $incident_update;
        $ifExists->Impact_Sms = $impact_sms;
        $ifExists->MTX_RFO  = $impact_sms;

        $result = $ifExists->save();

        if ($result) {


            if (file_exists($filePath)) {
                unlink($filePath);
            }


            if ($timeDifference < 24) {

                $wNumber = ['9820428545', '8411008100', '9889009701'];


                if ($category == "nss" || ($subcategory == 'bss-infra')) {


                    Log::channel('mtxinfra')->debug("==========Update Filter RCA Name ========={$rca_name}");

                    if (
                        stripos($rca_name, 'temperature') ||
                        stripos($rca_name, 'LOW_BATTERY') ||
                        stripos($rca_name, 'fire') ||
                        stripos($rca_name, 'LOW BATTERY') ||
                        stripos($rca_name, 'node down') ||
                        stripos($rca_name, 'DG Fail')  ||
                        stripos($rca_name, 'Node Down')

                    ) {

                        $whatsAppTitle = ($category == 'nss') ? 'New MTX Infra Incident' : 'New BSS Infra Incident';


                        $problem_status = in_array($problem_status, ['resolved', 'closed']) ? 'Closed(🟢)' : 'Open(🔴)';


                        $msg = "{$whatsAppTitle} -\n==================\n" .
                            "*1. Incident:* " . $rca_name .
                            "\n\n*2. Domain:* " . strtoupper($category) .
                            "\n\n*3. Location:* " . $zone . " - " . $circle_name . " (Site at- " . $site . ")" .
                            "\n\n*4. Alarm Status:* " . $problem_status .
                            "\n\n*5. Downtime:* " . $downtime_start_w .
                            "\n\n*6. Opentime:* " . $open_time .
                            "\n\n*7. Resolve Time:* " . $downtime_end_date .
                            "\n\n*8. Alarm Duration:* " . $MTX_MTTR .
                            "\n\n*9. Problem Details:* " . $brief_description .
                            "\n\n*10. RCA:* " . $rca_name .
                            "\n\n*11. HPSM TT:* " . $number .
                            "\n\n*12. Affected Node (IE):* " . $logical_name .
                            "\n\n*13. NSSID:* " . $MTX_NSSID .
                            "\n\n*14. Site Name:* " . $site;

                        foreach ($wNumber as $mnumber) {

                            $whatsAppData = [

                                "mobile" => $mnumber,
                                "message" => $msg,
                                'image_type' => 2,
                            ];

                            $this->sendMessage($whatsAppData);
                        }
                    }
                }
            }

            return $result;
        }
    }


    public function createHpsmAutoTT($destinationSuccessFolder, $filePath, $res_closure, $number, $open_time, $downtime_start, $vendor, $circle_name, $zone, $region, $domain, $site, $priority_code, $alarm_id, $logical_name, $specific_problem, $brief_description, $service_impact, $initial_impact, $update_action, $impact_sms, $prev_update_time, $downtime_end, $resolved_time, $closing_comments, $affected_item, $category, $rca_sms, $rca_name, $resolution, $issue_content, $remarks_sms, $subcategory, $problem_type, $severity, $opened_by, $updated_by, $priority_by_p, $subtype, $json_rcvd_time, $boo_vendor, $secondary_assignment_group, $record_update_time, $MTX_NSSID)
    {


        $alarm  =  new MTX_Alarm;

        if (isset($downtime_start)) {

            $downtime_start_date = date('Y-m-d H:i:s', strtotime($downtime_start));
            $downtime_start_time = date('H:i:s', strtotime($downtime_start));
        }

        if (isset($open_time)) {

            $open_date = date('Y-m-d H:i:s', strtotime($open_time));
            $open_time = date('H:i:s', strtotime($open_time));
        }

        $MTX_NSSID = $MTX_NSSID ?? null;


        if (isset($prev_update_time) && ($prev_update_time != null)) {
            $updated_date = date('Y-m-d H:i:s', strtotime($prev_update_time));
            $updated_time = date('H:i:s', strtotime($prev_update_time));

            $alarm->MTX_EVENT_UPDATE_DATE = $updated_date;
            $alarm->MTX_EVENT_UPDATE_TIME = $updated_time;
        } else {

            $alarm->MTX_EVENT_UPDATE_DATE = null;
            $alarm->MTX_EVENT_UPDATE_TIME = null;
        }



        if (isset($downtime_end) && ($downtime_end != null)) {

            $date2 = date('Y-m-d H:i:s', strtotime($downtime_end));
            $time2 = date('H:i:s', strtotime($downtime_end));

            $alarm->MTX_ALARM_END_DATE = $date2;
            $alarm->MTX_ALARM_END_TIME = $time2;
        } else {

            $alarm->MTX_ALARM_END_DATE = null;
            $alarm->MTX_ALARM_END_TIME = null;
        }

        if (isset($record_update_time)) {

            $record_update_time = date('Y-m-d H:i:s', strtotime($record_update_time));
            $alarm->record_update_time = $record_update_time;
        }


        $alarm->CURRENT_STATUS = 'OPEN';
        $alarm->CloudCatch_TT_Status = 'OPEN';
        $alarm->STATUS = 'OPEN';


        $rawCount = MTX_Alarm::count();
        $date = date('ymd');
        $time = date('his');


        $count = $rawCount + 1;

        switch ($count) {

            case (strlen($count) == 1):
                $zero = '00000';
                break;
            case (strlen($count) == 2):
                $zero = '0000';
                break;
            case (strlen($count) == 3):
                $zero = '000';
                break;
            case (strlen($count) == 4):
                $zero = '00';
                break;
            case (strlen($count) == 5):
                $zero = '0';
                break;
            default:
                $zero = '';
        }

        $MTX_UT_ID = "CC_{$domain}_" . $date . '_' . $time . '_' . $zero . $count;

        $alarm->MTX_UT_ID = $MTX_UT_ID;
        $alarm->MTX_HPSM_TT = $number;
        $alarm->MTX_HPSM_TT_CREATION_DATE = $open_date;
        $alarm->MTX_HPSM_TT_CREATION_TIME = $open_time;
        $alarm->MTX_ALARM_START_DATE =  $downtime_start_date;
        $alarm->MTX_ALARM_START_TIME = $downtime_start_time;
        $alarm->MTX_VENDOR = $vendor;
        $alarm->MTX_SPAN_CIR_NAME = $circle_name;
        $alarm->SPAN_CIRCLE_OWNER = $circle_name;
        $alarm->MTX_CITY = $circle_name;
        $alarm->MTX_ZONE = $zone;
        $alarm->MTX_SUB_ZONE = $region;
        $alarm->MTX_DOMAIN = $domain;
        $alarm->MTX_SITE_NAME = $site;
        $alarm->MTX_PRIORITY = $priority_code;
        $alarm->MTX_ALARM_ID = $alarm_id;
        $alarm->MTX_NODE_NAME = $logical_name;
        $alarm->MTX_SPECIFIC_PROBLEM = $specific_problem;
        $alarm->MTX_ALARM_ISSUES_DETAILS = $brief_description;
        $alarm->MTX_SERVICE_IMPACT = $service_impact;
        $alarm->MTX_IMPACT_DETAILS = $initial_impact;
        $alarm->MTX_UPDATE = $update_action;
        $alarm->MTX_RFO  = $impact_sms;
        $alarm->COMMENTS = $closing_comments;
        $alarm->AFFECTED_CI = $affected_item;
        $alarm->CATEGORY = strtoupper($category);
        $alarm->RCA = $rca_sms;
        $alarm->rca_name = $rca_name;
        $alarm->Impact_Sms = $impact_sms;
        $alarm->Resolution = $resolution;
        $alarm->Issue_Content = $issue_content;
        $alarm->Remark_Sms = $remarks_sms;
        $alarm->Sub_Category = strtoupper($subcategory);
        $alarm->Product_Type = $problem_type;
        $alarm->Severity = $severity;
        $alarm->CREATED_BY = $opened_by;
        $alarm->UPDATED_BY = $updated_by;
        $alarm->priority_by_p = $priority_by_p;
        $alarm->subtype = $subtype;
        $alarm->MTX_NSSID   = $MTX_NSSID;
        $alarm->json_rcvd_time = $json_rcvd_time;
        $alarm->IP_VENDOR = $boo_vendor;
        $alarm->Sec_Assignment = $secondary_assignment_group;
        $alarm->Domain = ($category == 'nss') ? 'MTX' : 'BSS';


        if ($res_closure == false) {

            Log::channel('mtxinfra')->debug('====CREATE TT MAIN FILTER RESOLUTION is FALSE==== Step6===');

            $check_bunchtt_within_5mins = MTX_Alarm::where('CREATED_AT', '>=', Carbon::now()->subMinutes(5))
                ->where('MTX_NODE_NAME', $logical_name)
                ->where('MTX_SPAN_CIR_NAME', $circle_name)
                ->first();

            $check_bunchtt_within_5minsbss = MTX_Alarm::where('CREATED_AT', '>=', Carbon::now()->subMinutes(5))
            ->where('MTX_NSSID', $MTX_NSSID)
            ->where('MTX_SPAN_CIR_NAME', $circle_name)
            ->first();


            $result = $alarm->save();




            // Grouping applicable only for PAC FAIL & PAC INPUT FAIL

            $isGroupingAlarm =
                (
                    stripos($rca_name, 'PAC FAIL') !== false ||
                    stripos($rca_name, 'PAC INPUT FAIL') !== false
                );

                $isGroupingBSSAlarm =
                (
                    stripos($rca_name, 'FireSmoke') !== false ||
                    stripos($rca_name, 'HighRoomTemperature') !== false ||
                    stripos($rca_name, 'LowBattery') !== false
                );

            $check_bunchtt_within_5mins = null;
            

            if ($isGroupingAlarm) {

                $check_bunchtt_within_5mins = MTX_Alarm::where('CREATED_AT', '>=', Carbon::now()->subMinutes(5))
                    ->where('MTX_NSSID', $MTX_NSSID)     
                    ->where('RCA_NAME', $rca_name)       
                    ->where('IS_BUNCH_TT', 'NO')          
                    ->where('id', '!=', $alarm->id)
                    ->first();
            }
            
            $check_bunchtt_within_5minsbss = null;

            if ($isGroupingBSSAlarm) {

                $check_bunchtt_within_5minsbss = MTX_Alarm::where('CREATED_AT', '>=', Carbon::now()->subMinutes(5))
                    ->where('MTX_NSSID', $MTX_NSSID)     
                    ->where('RCA_NAME', $rca_name)       
                    ->where('IS_BUNCH_TT', 'NO')          
                    ->where('id', '!=', $alarm->id)
                    ->first();
            }

            if ($result) {

                $wNumber = ['9820428545', '8411008100', '9889009701'];

                if ($category == 'nss' && $check_bunchtt_within_5mins) {

                    Log::channel('mtxinfra')->debug('====CREATE TT BUNCH TT==== Step7===');

                    try {

                        $childAlarms = new ChildAlarms;
                        $childAlarms->PARENT_ID = $check_bunchtt_within_5mins->id;
                        $childAlarms->ALARM_ID = $alarm->id;
                        $childAlarms->rca_name = $rca_name;
                        $childAlarms->save();

                        MTX_Alarm::where('id', $alarm->id)
                            ->update(['IS_BUNCH_TT' => 'YES']);
                    } catch (\Throwable $th) {

                        Log::channel('mtxinfra')->debug(
                            'ERROR IN BUNCH TT CREATION BLOCK: ' . $th->getMessage()
                        );
                    } 

                }
                    elseif ($category == 'bss' && $check_bunchtt_within_5minsbss) {

                        try {
                
                            $childAlarms = new ChildAlarms;
                            $childAlarms->PARENT_ID = $check_bunchtt_within_5minsbss->id;
                            $childAlarms->ALARM_ID = $alarm->id;
                            $childAlarms->rca_name = $rca_name;
                            $childAlarms->save();
                
                            MTX_Alarm::where('id', $alarm->id)
                                ->update(['IS_BUNCH_TT' => 'YES']);
                
                        } catch (\Throwable $th) {
                
                            Log::channel('mtxinfra')->debug(
                                'ERROR IN BSS BUNCH TT CREATION BLOCK: ' . $th->getMessage()
                            );
                        }
                
                    } else {

                    if ($category == "nss" || $subcategory == 'bss-infra') {

                        $whatsAppTitle = ($category == 'nss')
                            ? 'New MTX Infra Incident'
                            : 'New BSS Infra Incident';

                        if (
                            stripos($rca_name, 'temperature') !== false ||
                            stripos($rca_name, 'LOW_BATTERY') !== false ||
                            stripos($rca_name, 'fire') !== false ||
                            stripos($rca_name, 'LOW BATTERY') !== false ||
                            stripos($rca_name, 'node down') !== false ||
                            stripos($rca_name, 'DG Fail') !== false ||
                            stripos($rca_name, 'LOW DC') !== false
                        ) {

                            Log::channel('mtxinfra')->debug(
                                '====CREATE TT Send WhatsApp==== Step8==='
                            );

                            $msg = "{$whatsAppTitle} -\n==================\n" .
                                "*1. Incident:* " . $rca_name .
                                "\n\n*2. Domain:* " . strtoupper($category) .
                                "\n\n*3.Location:* " . $zone . " - " . $circle_name . " (Site at- " . $site . ")" .
                                "\n\n*4. Alarm Status:* Open(🔴)" .
                                "\n\n*5. Downtime:* " . $downtime_start_date .
                                "\n\n*6. Opentime:* " . $open_date .
                                "\n\n*7. Problem Details:* " . $brief_description .
                                "\n\n*8. RCA:* " . $rca_name .
                                "\n\n*9. HPSM TT:* " . $number .
                                "\n\n*10. Affected Node (IE):* " . $logical_name .
                                "\n\n*11. NSSID:* " . $MTX_NSSID .
                                "\n\n*12. Site Name:* " . $site;

                            foreach ($wNumber as $mnumber) {

                                Log::channel('smartcall')->debug(
                                    "WhatsApp Number {$mnumber}"
                                );

                                $whatsAppData = [
                                    "mobile" => $mnumber,
                                    "message" => $msg,
                                    "image_type" => 1,
                                ];

                                $this->sendMessage($whatsAppData);
                            }
                        }
                    }

                    // Parent TT or Normal TT
                    MTX_Alarm::where('id', $alarm->id)
                        ->update(['IS_BUNCH_TT' => 'NO']);
                }
            }



            if ($alarm->save()) {

                $sourceFilePath = $filePath;

                $destinationFilePath = $destinationSuccessFolder . basename($sourceFilePath);

                if (file_exists($sourceFilePath)) {

                    if (rename($sourceFilePath, $destinationFilePath)) {

                        // Attempt to delete the source file
                        if (!file_exists($sourceFilePath)) {

                            echo "File Successfully Moved and Source Deleted============" . $sourceFilePath . "<br>";
                        } else {

                            echo "Failed to Delete Source File============" . $sourceFilePath . "<br>";
                        }
                    } else {

                        Log::channel('mtxinfra')->debug('SOURCE FILE IS NOT MOVED');
                    }
                } else {
                    Log::channel('mtxinfra')->debug('===SOURCE FILE DOES NOT EXIST');
                }

                Log::channel('mtxinfra')->debug('TT CREATED & INSERTED INTO DB');
            } else {

                Log::channel('mtxinfra')->debug("TT NOT INSERTED INTO DB === " . $category . " === " . $number);
            }

            return $result;
        } elseif ($res_closure == true) {


            $currentDate = date('Y-m-d');
            $filterCriteria1 = 'RFO_Awaited_Auto_Resolved';
            $dateWiseErrorBucketFolder = public_path('Error_Bucket/' . $currentDate);

            // Check if the directory already exists
            if (!file_exists($dateWiseErrorBucketFolder)) {
                mkdir($dateWiseErrorBucketFolder, 0777, true);
                chmod($dateWiseErrorBucketFolder, 0777);
            }

            $filterCriteria1FilePath = public_path('Error_Bucket/' . $currentDate . '/error_log_' . $filterCriteria1 . '.json');

            try {
                // Check if the file exists
                if (file_exists($filterCriteria1FilePath)) {

                    $filterCriteria1JsonData = json_decode(file_get_contents($filterCriteria1FilePath), true);
                    chmod($filterCriteria1FilePath, 0777);

                    // Check if the data already exists in the array
                    $exists = false;
                    foreach ($filterCriteria1JsonData as $entry) {
                        if ($entry['MTX_HPSM_TT'] == $number) {
                            $exists = true;
                            break;
                        }
                    }

                    if (!$exists) {
                        // Construct new error data array
                        $new_error_data = array(

                            "MTX_HPSM_TT" => $number,
                            'MTX_HPSM_TT_CREATION_DATE' => $open_date,
                            'MTX_ALARM_START_DATE' => $downtime_start_date,
                            'MTX_VENDOR' => $vendor,
                            'MTX_SPAN_CIR_NAME' => $circle_name,
                            'MTX_NODE_NAME' => $logical_name,
                            'CATEGORY' => strtoupper($category),
                            'Sub_Category' => strtoupper($subcategory),
                            'subtype' => $subtype,
                            'MTX_PRIORITY' => $priority_code,
                            'rca_name' => $rca_name,
                            'Resolution' => $resolution,
                            'Issue_Content' => $issue_content,
                            "Remarks" => $resolution,
                            "current_date_time" => date('Y-m-d H:i:s'),
                            "Error_Bucket" => 'YES',
                        );

                        // Append new error data to the array
                        $filterCriteria1JsonData[] = $new_error_data;

                        // Write updated array back to the error log file
                        file_put_contents($filterCriteria1FilePath, json_encode($filterCriteria1JsonData));

                        // Log debug message
                        Log::debug("Invalid TT - RFO resolved");
                    } else {
                        // Log debug message indicating duplicate data
                        Log::debug("Duplicate entry found for TT number: " . $number);
                    }
                } else {
                    // Log debug message if the file does not exist
                    $filterCriteria1JsonData = array();

                    $new_error_data = array(

                        "MTX_HPSM_TT" => $number,
                        'MTX_HPSM_TT_CREATION_DATE' => $open_date,
                        'MTX_ALARM_START_DATE' => $downtime_start_date,
                        'MTX_VENDOR' => $vendor,
                        'MTX_SPAN_CIR_NAME' => $circle_name,
                        'MTX_NODE_NAME' => $logical_name,
                        'CATEGORY' => strtoupper($category),
                        'Sub_Category' => strtoupper($subcategory),
                        'subtype' => $subtype,
                        'MTX_PRIORITY' => $priority_code,
                        'rca_name' => $rca_name,
                        'Resolution' => $resolution,
                        'Issue_Content' => $issue_content,
                        "Remarks" => $resolution,
                        "current_date_time" => date('Y-m-d H:i:s'),

                    );

                    $filterCriteria1JsonData[] = $new_error_data;
                    file_put_contents($filterCriteria1FilePath, json_encode($filterCriteria1JsonData));
                    chmod($filterCriteria1FilePath, 0777);
                }
            } catch (\Throwable $th) {
                // Log error if an exception occurs
                Log::channel('mtxinfra')->debug("Error occurred while processing RFO resolved: " . $th->getMessage());
            }

            if (file_exists($filePath)) {
                unlink($filePath);
            }
        } else {

            if (file_exists($filePath)) {
                unlink($filePath);
            }

            Log::channel('mtxinfra')->debug("Something went to wrong");
        }
    }




    // public function FileBasedErrorBucket($number, $open_time, $downtime_end, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark, $MTX_NSSID)
    // {
    //     $currentDate = date('Y-m-d');
    //     $filterCriteriaIssueContent = 'issue_content_external_alarm';
    //     $dateWiseErrorBucketFolder = public_path('Error_Bucket/' . $currentDate);

    //     // Create directory if not exists
    //     if (!file_exists($dateWiseErrorBucketFolder)) {
    //         mkdir($dateWiseErrorBucketFolder, 0777, true);
    //         chmod($dateWiseErrorBucketFolder, 0777);
    //     }

    //     $issueContentFilePath = public_path('Error_Bucket/' . $currentDate . '/error_log_' . $filterCriteriaIssueContent . '.json');

    //     try {
    //         if (file_exists($issueContentFilePath)) {
    //             chmod($issueContentFilePath, 0777);

    //             // Read JSON content
    //             $fileContent = file_get_contents($issueContentFilePath);
    //             $issueContentJsonData = json_decode($fileContent, true);

    //             // ✅ Fix: Handle empty or invalid JSON
    //             if (!is_array($issueContentJsonData)) {
    //                 Log::channel('mtxinfra')->debug("Invalid or empty JSON file, resetting: " . $issueContentFilePath);
    //                 $issueContentJsonData = [];
    //             }

    //             $exists = false;
    //             foreach ($issueContentJsonData as $entry) {
    //                 if (isset($entry['MTX_HPSM_TT']) && $entry['MTX_HPSM_TT'] == $number) {
    //                     $exists = true;
    //                     break;
    //                 }
    //             }

    //             Log::channel('mtxinfra')->debug('Error Log File exists: ' . (file_exists($issueContentFilePath) ? 'YES' : 'NO'));

    //             if (!$exists) {
    //                 $new_error_data = [
    //                     "MTX_HPSM_TT" => $number,
    //                     'MTX_HPSM_TT_CREATION_DATE' => $open_time,
    //                     'MTX_ALARM_END_DATE' => $downtime_end,
    //                     'MTX_ALARM_START_DATE' => $downtime_start,
    //                     'MTX_VENDOR' => $vendor,
    //                     'MTX_SPAN_CIR_NAME' => $circle_name,
    //                     'MTX_NODE_NAME' => $logical_name,
    //                     'CATEGORY' => strtoupper($category),
    //                     'Sub_Category' => strtoupper($subcategory),
    //                     'subtype' => $subtype,
    //                     'MTX_PRIORITY' => $priority_code,
    //                     'rca_name' => $rca_name,
    //                     'Resolution' => $resolution,
    //                     'Issue_Content' => $issue_content,
    //                     "Remarks" => $remark,
    //                     "NSSID" => $MTX_NSSID,
    //                     "current_date_time" => date('Y-m-d H:i:s'),
    //                     "Error_Bucket" => 'YES',
    //                 ];

    //                 $issueContentJsonData[] = $new_error_data;

    //                 file_put_contents($issueContentFilePath, json_encode($issueContentJsonData, JSON_PRETTY_PRINT));
    //             } else {
    //                 Log::channel('mtxinfra')->debug("Duplicate TT found in Error Log: " . $number);
    //             }
    //         } else {
    //             try {
    //                 $issueContentJsonData = [];
    //                 $new_error_data = [
    //                     "MTX_HPSM_TT" => $number,
    //                     'MTX_HPSM_TT_CREATION_DATE' => $open_time,
    //                     'MTX_ALARM_END_DATE' => $downtime_end,
    //                     'MTX_ALARM_START_DATE' => $downtime_start,
    //                     'MTX_VENDOR' => $vendor,
    //                     'MTX_SPAN_CIR_NAME' => $circle_name,
    //                     'MTX_NODE_NAME' => $logical_name,
    //                     'CATEGORY' => strtoupper($category),
    //                     'Sub_Category' => strtoupper($subcategory),
    //                     'subtype' => $subtype,
    //                     'MTX_PRIORITY' => $priority_code,
    //                     'rca_name' => $rca_name,
    //                     'Resolution' => $resolution,
    //                     'Issue_Content' => $issue_content,
    //                     "Remarks" => $remark,
    //                     "NSSID" => $MTX_NSSID,
    //                     "current_date_time" => date('Y-m-d H:i:s'),
    //                     "Error_Bucket" => 'YES',
    //                 ];

    //                 $issueContentJsonData[] = $new_error_data;

    //                 file_put_contents($issueContentFilePath, json_encode($issueContentJsonData, JSON_PRETTY_PRINT));
    //                 chmod($issueContentFilePath, 0777);

    //             } catch (\Throwable $th) {
    //                 Log::channel('mtxinfra')->debug('Error while creating new JSON file: ' . $th->getMessage());
    //             }
    //         }
    //     } catch (\Throwable $th) {
    //         Log::channel('mtxinfra')->debug('Error occurred while processing Issue_Content Error Bucket File: ' . $th->getMessage());
    //     }

    //     // Delete the processed file
    //     if (file_exists($filePath)) {
    //         Log::channel('mtxinfra')->debug("File Deleted: {$filePath}");
    //         unlink($filePath);
    //     }
    // }



    public function FileBasedErrorBucket(
        $number,
        $open_time,
        $downtime_end,
        $downtime_start,
        $vendor,
        $circle_name,
        $logical_name,
        $category,
        $subcategory,
        $subtype,
        $priority_code,
        $rca_name,
        $resolution,
        $issue_content,
        $filePath,
        $remark,
        $MTX_NSSID
    ) {
        $currentDate = date('Y-m-d');
        $filterCriteriaIssueContent = 'issue_content_external_alarm';
        $dateWiseErrorBucketFolder = public_path('Error_Bucket/' . $currentDate);

        // ✅ Create directory if not exists
        if (!file_exists($dateWiseErrorBucketFolder)) {
            mkdir($dateWiseErrorBucketFolder, 0777, true);
            chmod($dateWiseErrorBucketFolder, 0777);
        }

        $issueContentFilePath = public_path('Error_Bucket/' . $currentDate . '/error_log_' . $filterCriteriaIssueContent . '.json');

        try {
            // ✅ Log start of process
            Log::channel('mtxinfra')->debug('====>>>> Processing FileBasedErrorBucket for TT: ' . $number);

            // ✅ If file exists, read and decode it
            if (file_exists($issueContentFilePath)) {
                chmod($issueContentFilePath, 0777);

                $issueContentJsonData = json_decode(file_get_contents($issueContentFilePath), true);
                //Log::channel('mtxinfra')->debug('====>>>> Existing file data loaded', ['data' => $issueContentJsonData]);

                $exists = false;
                foreach ($issueContentJsonData as $entry) {
                    if ($entry['MTX_HPSM_TT'] == $number) {
                        $exists = true;
                        break;
                    }
                }

                // ✅ Add new entry if not duplicate
                if (!$exists) {
                    $new_error_data = [
                        "MTX_HPSM_TT" => $number,
                        'MTX_HPSM_TT_CREATION_DATE' => $open_time,
                        'MTX_ALARM_END_DATE' => $downtime_end,
                        'MTX_ALARM_START_DATE' => $downtime_start,
                        'MTX_VENDOR' => $vendor,
                        'MTX_SPAN_CIR_NAME' => $circle_name,
                        'MTX_NODE_NAME' => $logical_name,
                        'CATEGORY' => strtoupper($category),
                        'Sub_Category' => strtoupper($subcategory),
                        'subtype' => $subtype,
                        'MTX_PRIORITY' => $priority_code,
                        'rca_name' => $rca_name,
                        'Resolution' => $resolution,
                        'Issue_Content' => $issue_content,
                        "Remarks" => $remark,
                        "NSSID" => $MTX_NSSID,
                        "current_date_time" => date('Y-m-d H:i:s'),
                        "Error_Bucket" => 'YES',
                    ];

                    $issueContentJsonData[] = $new_error_data;

                    file_put_contents($issueContentFilePath, json_encode($issueContentJsonData, JSON_PRETTY_PRINT), LOCK_EX);
                    //Log::channel('mtxinfra')->debug('====>>>> New entry added successfully', ['new_data' => $new_error_data]);
                } else {
                    Log::channel('mtxinfra')->debug("Duplicate TT found in Error Log with HPSMTT number: {$number}");
                }
            }
            // ✅ If file does not exist, create it
            else {
                try {
                    $new_error_data = [
                        "MTX_HPSM_TT" => $number,
                        'MTX_HPSM_TT_CREATION_DATE' => $open_time,
                        'MTX_ALARM_END_DATE' => $downtime_end,
                        'MTX_ALARM_START_DATE' => $downtime_start,
                        'MTX_VENDOR' => $vendor,
                        'MTX_SPAN_CIR_NAME' => $circle_name,
                        'MTX_NODE_NAME' => $logical_name,
                        'CATEGORY' => strtoupper($category),
                        'Sub_Category' => strtoupper($subcategory),
                        'subtype' => $subtype,
                        'MTX_PRIORITY' => $priority_code,
                        'rca_name' => $rca_name,
                        'Resolution' => $resolution,
                        'Issue_Content' => $issue_content,
                        "Remarks" => $remark,
                        "NSSID" => $MTX_NSSID,
                        "current_date_time" => date('Y-m-d H:i:s'),
                        "Error_Bucket" => 'YES',
                    ];

                    $issueContentJsonData = [$new_error_data];

                    file_put_contents($issueContentFilePath, json_encode($issueContentJsonData, JSON_PRETTY_PRINT), LOCK_EX);

                    //Log::channel('mtxinfra')->debug('====>>>> New error log file created successfully', ['file' => $issueContentFilePath]);
                } catch (\Throwable $th) {
                    Log::channel('mtxinfra')->debug('Error while creating new Error Log File: ' . $th->getMessage());
                }
            }
        } catch (\Throwable $th) {
            Log::channel('mtxinfra')->debug('Error occurred while processing Issue_Content Error Bucket File: ' . $th->getMessage());
        }

        // ✅ Delete processed file if exists
        if (file_exists($filePath)) {
            Log::channel('mtxinfra')->debug("File Deleted: {$filePath}");
            unlink($filePath);
        }
    }




    // public function FileBasedErrorBucket($number,$open_time,$downtime_end,$downtime_start,$vendor,$circle_name,$logical_name,$category,$subcategory,$subtype,$priority_code,$rca_name,$resolution,$issue_content,$filePath,$remark,$MTX_NSSID){


    //     $currentDate = date('Y-m-d');
    //     $filterCriteriaIssueContent = 'issue_content_external_alarm';
    //     $dateWiseErrorBucketFolder = public_path('Error_Bucket/'.$currentDate);
    //     // Check if the directory already exists
    //     if(!file_exists($dateWiseErrorBucketFolder)) {

    //         mkdir($dateWiseErrorBucketFolder, 0777, true);
    //         chmod($dateWiseErrorBucketFolder, 0777);
    //     }


    //     $issueContentFilePath = public_path('Error_Bucket/'.$currentDate . '/error_log_' .$filterCriteriaIssueContent. '.json');


    //     try {

    //         if (file_exists($issueContentFilePath)) {
    //             chmod($issueContentFilePath, 0777);
    //             $issueContentJsonData = json_decode(file_get_contents($issueContentFilePath), true);

    //             $exists = false;
    //             foreach ($issueContentJsonData as $entry) {
    //                 if ($entry['MTX_HPSM_TT'] == $number) {
    //                     $exists = true;
    //                     break;
    //                 }
    //             }

    //             if (!$exists) {
    //                 // Construct new error data array
    //                 $new_error_data = array(
    //                     "MTX_HPSM_TT" => $number,
    //                     'MTX_HPSM_TT_CREATION_DATE' => $open_time,
    //                     'MTX_ALARM_END_DATE' => $downtime_end,
    //                     'MTX_ALARM_START_DATE' => $downtime_start,
    //                     'MTX_VENDOR' => $vendor,
    //                     'MTX_SPAN_CIR_NAME' => $circle_name,
    //                     'MTX_NODE_NAME' => $logical_name,
    //                     'CATEGORY' => strtoupper($category),
    //                     'Sub_Category' => strtoupper($subcategory),
    //                     'subtype' => $subtype,
    //                     'MTX_PRIORITY' => $priority_code,
    //                     'rca_name' => $rca_name,
    //                     'Resolution' => $resolution,
    //                     'Issue_Content' => $issue_content,
    //                     "Remarks" => $remark,
    //                     "NSSID"=>$MTX_NSSID,
    //                     "current_date_time" => date('Y-m-d H:i:s'),
    //                     "Error_Bucket"=>'YES',

    //                 );

    //                 // Append new error data to the array
    //                 $issueContentJsonData[] = $new_error_data;

    //                 file_put_contents($issueContentFilePath, json_encode($issueContentJsonData));
    //             } else {

    //                 Log::channel('mtxinfra')->debug("Duplicate TT in Error Log is found with HPSMTT number: " . $number);

    //             }
    //         }else {


    //             try{

    //                 $issueContentJsonData = [];
    //                 $new_error_data = array(
    //                     "MTX_HPSM_TT" => $number,
    //                     'MTX_HPSM_TT_CREATION_DATE' => $open_time,
    //                     'MTX_ALARM_END_DATE' => $downtime_end,
    //                     'MTX_ALARM_START_DATE' => $downtime_start,
    //                     'MTX_VENDOR' => $vendor,
    //                     'MTX_SPAN_CIR_NAME' => $circle_name,
    //                     'MTX_NODE_NAME' => $logical_name,
    //                     'CATEGORY' => strtoupper($category),
    //                     'Sub_Category' => strtoupper($subcategory),
    //                     'subtype' => $subtype,
    //                     'MTX_PRIORITY' => $priority_code,
    //                     'rca_name' => $rca_name,
    //                     'Resolution' => $resolution,
    //                     'Issue_Content' => $issue_content,
    //                     "Remarks" => $remark,
    //                     "NSSID"=>$MTX_NSSID,
    //                     "current_date_time" => date('Y-m-d H:i:s'),
    //                     "Error_Bucket"=>'YES',
    //                 );


    //                 $issueContentJsonData[] = $new_error_data;


    //                 file_put_contents($issueContentFilePath, json_encode($issueContentJsonData));

    //                 chmod($issueContentFilePath, 0777);


    //             }catch (\Throwable $th) {


    //                 Log::channel('mtxinfra')->debug('Error Log File is not created'.$th->getMessage());
    //             }

    //         }
    //     } catch (\Throwable $th) {


    //         Log::channel('mtxinfra')->debug('Error occurred while processing Issue_Content Error Bucket File: '.$th->getMessage());
    //     }

    //     if (file_exists($filePath)) {

    //         Log::channel('mtxinfra')->debug("File Deleted: {$filePath}");
    //         unlink($filePath);
    //     }
    // }



    public function sendMailForTTStatus($priority, $sec_assignment, $subtype, $mtx_zone, $number, $circle_name, $open_time, $MTX_PRIORITY, $vendor, $node_type, $specific_problem, $node_name, $node_id, $domain, $status, $category, $brief_description, $downtime_start, $subcategory)
    {



        $mailData = [

            'priority' => $priority,
            'sec_assignment' => $sec_assignment,
            'subtype' => $subtype,
            'mtx_zone' => $mtx_zone,
            'number' => $number,
            'circle_name' => $circle_name,
            'open_time' => $open_time,
            'MTX_PRIORITY' => $MTX_PRIORITY,
            'vendor' => $vendor,
            'node_type' => $node_type,
            'specific_problem' => $specific_problem,
            'node_name' => $node_name,
            'domain' => $domain,
            'node_id' => $node_id,
            'category' => $category,
            'brief_description' => $brief_description,
            'downtime_start' => $downtime_start,
        ];

        Log::channel('mtxinfra')->debug($mailData);

        $teamBgColor = '';


        $downtime_start = date('Y-m-d H:i:s', strtotime($downtime_start));
        $mailHeader = '';

        $domain = '';

        switch (strtoupper($category)) {

            case 'NSS':
                $domain = 'MTX';
                break;
            case 'BSS':
                $domain = 'BSS';
                break;
            default:
                $domain = ''; // or any other default value
                break;
        }


        if ($category == 'nss' || ($category == "bss" && $subcategory == 'bss-infra')) {
            $mailHeader = "{$sec_assignment} at {$subtype}  {$mtx_zone}_{$number}";
        } else {
            $mailHeader = "{$brief_description} at {$mtx_zone} - {$circle_name} since {$downtime_start}";
        }




        if (str_contains($priority, 'P1') || str_contains($priority, 'P2') || str_contains($priority, 'P3') || str_contains($priority, 'P4') || str_contains($priority, 'P5')) {


            if (str_contains($priority, 'P1')) {
                $teamBgColor = 'red';
            } elseif (str_contains($priority, 'P2')) {
                $teamBgColor = 'red';
            } elseif (str_contains($priority, 'P3')) {
                $teamBgColor = "orange";
            } else {

                $teamBgColor = "#FFD580";
            }

            $closed_status_array = array('closed', 'resolved', 'close', 'resolve');

            if (in_array($status, $closed_status_array)) {

                $teamBgColor = 'green';
            }

            $mail_content = '
            <html>
                <head>
                <style>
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
            
                    th,
                    td {
                    border: 1px solid #ccc;
                    padding: 8px;
                    text-align: left;
                    }
            
                    ul {
                    margin: 0;
                    padding-left: 20px;
                    }
            
                    .teambg {
                    background-color: ' . $teamBgColor . ';
                    }
                </style>
                </head>
                <body>
                <div class="container">
                    <div class="teambg">
                    <h1>Dear Team,</h1>
                    <h1>' . $mailHeader . '</h1>
                    </div>
                    
                    <table>
                    <thead>
                        <tr>
                        <th>Sl. No.</th>
                        <th>Incident Details</th>
                        <th>Description</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr>
                            <td>1</td>
                            <td>Circle</td>
                            <td>' . $circle_name . '</td>
                        </tr>

                        <tr>
                            <td>2</td>
                            <td>Domain</td>
                            <td>' . $domain . '</td>
                        </tr>

                        <tr>
                            <td>3</td>
                            <td>Alarm Occurred Time</td>
                            <td>' . $open_time . '</td>
                        </tr>

                        <tr>
                            <td>4</td>
                            <td>Priroty</td>
                            <td>' . $MTX_PRIORITY . '</td>
                        </tr>

                        <tr>
                            <td>5</td>
                            <td>TT Number</td>
                            <td>' . $number . '</td>
                        </tr>

                        <tr>
                            <td>6</td>
                            <td>Vendor</td>
                            <td>' . $vendor . '</td>
                        </tr>

                        <tr>
                            <td>7</td>
                            <td>Node Type</td>
                            <td>' . $node_type . '</td>
                        </tr>

                        <tr>
                            <td>8</td>
                            <td>Node Name</td>
                            <td>' . $node_name . '</td>
                        </tr>

                        <tr>
                            <td>9</td>
                            <td>Node ID</td>
                            <td>' . $node_id . '</td>
                        </tr>

                        <tr>
                            <td>10</td>
                            <td>Issue Details</td>
                            <td>' . $brief_description . '</td>
                        </tr>

                        <tr>
                            <td>11</td>
                            <td>Impact Sms</td>
                            <td>' . $brief_description . '</td>
                        </tr>


                        <tr>
                            <td>12</td>
                            <td>Alarm Slogan (Specific Problem)</td>
                            <td>' . $specific_problem . '</td>
                        </tr>

                        <tr>
                            <td>13</td>
                            <td>Status</td>
                            <td>' . strtoupper($status) . '</td>
                        </tr>

                    </tbody>
                    </table>
                    <p>Regards, <br>SNOC INM Team <br>Note – This is a system-generated mail. </p>
                </div>
                </body>
            </html>';




            //$partial_subject = "New " . strtoupper($category) . " TT";

            $partial_subject = "MTX/BSS Infra - " . $domain . " TT";

            $subject = $partial_subject . ' - ' . $sec_assignment . ' at ' . $subtype . ' ' . $mtx_zone . '_' . $node_name . ' since ' . $open_time;


            $to = '';
            $cc = '';

            $response = CustomHelpers::sendMailSSH($to, $cc, $subject, $mail_content);


            Log::channel('mtxinfra')->debug('Start Response from sendMailForTTStatus function:');

            Log::channel('mtxinfra')->debug($response);

            Log::channel('mtxinfra')->debug('End Response from sendMailForTTStatus function:');

            return $response;
        }
    }



    public function createErrorBucket($filePath, $number, $status, $vendor, $node_name, $circle_name, $category, $subcategory, $subtype, $open_time, $problem_type, $rca_name, $severity, $MTX_PRIORITY, $opened_by, $remark, $issue_content = null)
    {


        // if( (str_contains($MTX_PRIORITY, "P1")) || (str_contains($MTX_PRIORITY, "P2")) || (str_contains($MTX_PRIORITY, "P3")) || (str_contains($MTX_PRIORITY, "P4")) || (str_contains($MTX_PRIORITY, "P5")) ) {

        if (preg_match('/P[1-5]/', $MTX_PRIORITY)) {


            log::debug("Create ErrorBucket: Category: $category , MTX_PRIORITY: $MTX_PRIORITY, Status: $status, 
                Remark: $remark");


            if ($category == "nss") {

                $this->errorBucketAccordingToCategoryPriority($filePath, $number, $status, $vendor, $node_name, $circle_name, $category, $subcategory, $subtype, $open_time, $problem_type, $rca_name, $severity, $MTX_PRIORITY, $opened_by, $remark, $issue_content);
            }


            if ($category == "bss" && ($subcategory == 'bss-infra')) {


                $this->errorBucketAccordingToCategoryPriority($filePath, $number, $status, $vendor, $node_name, $circle_name, $category, $subcategory, $subtype, $open_time, $problem_type, $rca_name, $severity, $MTX_PRIORITY, $opened_by, $remark, $issue_content);
            }
        }
    }


    public function errorBucketAccordingToCategoryPriority($filePath, $number, $status, $vendor, $node_name, $circle_name, $category, $subcategory, $subtype, $open_time, $problem_type, $rca_name, $severity, $MTX_PRIORITY, $opened_by, $remark, $issue_content)
    {

        $log = new ErrorBucket();
        $log->number = $number;
        $log->status = $status;
        $log->vendor = $vendor;
        $log->node_name = $node_name;
        $log->circle_name = $circle_name;
        $log->category = strtoupper($category);
        $log->sub_category = ucwords($subcategory);
        $log->subtype = strtoupper($subtype);
        $log->open_time = $open_time;
        $log->problem_type = $problem_type;
        $log->rca_name = $rca_name;
        $log->severity = $severity;
        $log->MTX_PRIORITY = $MTX_PRIORITY;
        $log->opened_by = $opened_by;
        $log->remark = $remark;
        $log->issue_content = $issue_content;
        $log->save();

        if ($log->save()) {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        try {

            DB::table('error_bucket_live')->where('STATUS', 'error')->delete();
            DB::table('error_bucket_live')->insert([
                'MTX_HPSM_TT' => $number,
                'CURRENT_STATUS' => $status,
                'CATEGORY' => $category,
                'SUBTYPE' => $subtype,
                'STATUS' => "error",
            ]);
        } catch (\Exception $e) {
            Log::debug('Error inserting data into mtx_tbl_nds_alarm_live: ' . $e->getMessage());
        }
    }

    public function deleteJSONFile(Request $request)
    {
        try {
            $sourceFolder = public_path('MTXFEEDS');
            $files = File::files($sourceFolder);
            $iterator = 1;

            foreach ($files as $file) {
                $filePath = $file->getPathname();

                // ✅ Safety check: skip missing files
                if (!file_exists($filePath)) {
                    Log::channel('deleteBSSJsonFile')->warning("Skipped missing file: $filePath");
                    continue;
                }

                // ✅ Try reading the file safely
                $fileContents = @file_get_contents($filePath);
                if ($fileContents === false) {
                    Log::channel('deleteBSSJsonFile')->error("Unable to read file: $filePath");
                    continue;
                }

                // ✅ Decode JSON safely
                $requestData = json_decode($fileContents, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    Log::channel('deleteBSSJsonFile')->error("Invalid JSON format in: $filePath");
                    continue;
                }

                // 🔹 Extract relevant fields
                $MTX_NSSID      = $requestData['nss_id'] ?? null;
                $subcategory    = strtolower($requestData['subcategory'] ?? '');
                $category       = strtolower($requestData['category'] ?? '');
                $subtype        = strtolower($requestData['subtype'] ?? '');
                $number         = $requestData['number'] ?? '';
                $open_time      = $requestData['open_time'] ?? null;
                $downtime_end   = $requestData['downtime_end'] ?? null;
                $downtime_start = $requestData['downtime_start'] ?? null;
                $vendor         = $requestData['vendor'] ?? null;
                $circle_name    = $requestData['location_full_name'] ?? null;
                $logical_name   = $requestData['logical_name'] ?? null;
                $priority_code  = $requestData['priority_code'] ?? null;
                $rca_name       = $requestData['rca_name'] ?? null;
                $resolution     = $requestData['resolution'] ?? null;
                $issue_content  = $requestData['issue_content'] ?? null;

                // ✅ Skip deletion for specific subtypes
                $skipSubtypes = ['bsc', 'bsc_nokia', 'rnc'];
                if (in_array($subtype, $skipSubtypes)) {
                    Log::channel('deleteBSSJsonFile')->info("Skipped file due to subtype '{$subtype}': {$filePath}");
                    continue;
                }

                // 🔹 Process BSS category
                if ($category == "bss" && $subcategory == "bss-infra") {

                    $BSS_BTS_ALARM = Esclation::where('NSS_ID', $MTX_NSSID)->first();

                    if ($BSS_BTS_ALARM !== null) {
                        Log::channel('deleteBSSJsonFile')->debug("BTS ALARM Created for NSSID: {$MTX_NSSID}");
                        echo "Data matched \n";
                    } else {
                        $remark = 'NSSID does not exist in EM - By Aakruti';
                        Log::channel('deleteBSSJsonFile')->debug("NSSID: {$MTX_NSSID} does not exist in EM");
                        echo "Data Not matched \n";

                        $this->FileBasedErrorBucket(
                            $number,
                            $open_time,
                            $downtime_end,
                            $downtime_start,
                            $vendor,
                            $circle_name,
                            $logical_name,
                            $category,
                            $subcategory,
                            $subtype,
                            $priority_code,
                            $rca_name,
                            $resolution,
                            $issue_content,
                            $filePath,
                            $remark,
                            $MTX_NSSID
                        );
                    }
                }

                $iterator++;
            }

            Log::channel('deleteBSSJsonFile')->info("JSON file processing completed. Total files processed: {$iterator}");
        } catch (\Exception $e) {
            Log::channel('deleteBSSJsonFile')->error("Error in deleteJSONFile(): " . $e->getMessage());
        }
    }



    public function readJSON1(Request $request)
    {

        Log::channel('mtxinfra')->debug('====MTXInfra Read JSON Function Fire======');

        try {


            $filePath = '';
            $files = File::files(public_path('MTXFEEDS1'));
            $iterator = 1;
            $twoDaysAgo = Carbon::now()->subDays(2);

            foreach ($files as $file) {

                $filePath = $file->getPathname();



                $fileContents = file_get_contents($filePath);
                $sourceFilePath = $filePath;

                $destinationSuccessFolder = public_path('FeedResults/');

                if (!file_exists($destinationSuccessFolder)) {
                    mkdir($destinationSuccessFolder, 0777, true);
                }

                $request = json_decode($fileContents, true);


                if (json_last_error() !== JSON_ERROR_NONE) {
                    Log::channel('mtxinfra')->debug("INVALID JSON, SKIPPED: {$filePath}");
                    continue;
                }

                $feedDate = null;
                try {
                    if (!empty($request['json_rcvd_time'])) {
                        $feedDate = Carbon::parse($request['json_rcvd_time']);
                    } elseif (!empty($request['open_time'])) {
                        $feedDate = Carbon::parse($request['open_time']);
                    }
                } catch (\Exception $e) {
                    Log::channel('mtxinfra')->debug("INVALID DATE IN JSON, SKIPPED DATE CHECK: {$filePath}");
                }

                if ($feedDate !== null && $feedDate->lt($twoDaysAgo)) {
                    unlink($filePath);
                    Log::channel('mtxinfra')->debug("DELETED OLD jsoN (>2 DAYS): {$filePath}, feed date: {$feedDate}");
                    continue;
                }


                $number = $request['number'] ?? '';
                $category = $request['category'] ?? '';
                $open_time = $request['open_time'] ?? null;
                $priority_code = $request['priority_code'] ?? null;
                $severity = $request['severity'] ?? null;
                $assignment = $request['assignment'] ?? null;
                $status = $request['status'] ?? null;
                $vendor = $request['vendor'] ?? null;
                $cause_code = $request['cause_code'] ?? null;
                $resolution_code = $request['resolution_code'] ?? null;
                $logical_name = $request['logical_name'] ?? null;
                $resolution = $request['resolution'] ?? null;
                $affected = $request['affected'] ?? null;
                $downtime_start = $request['downtime_start'] ?? null;
                $json_rcvd_time = $request['json_rcvd_time'] ?? null;
                $update_action = $request['update_action'] ?? null;
                $count = $request['count'] ?? 0;
                $parent = $request['parent'] ?? null;
                $domain = $request['domain'] ?? null;
                $closing_comments = $request['closing_comments'] ?? null;
                $cs_code = $request['cs_code'] ?? null;
                $start_time = $request['start_time'] ?? null;
                $brief_description = $request['brief_description'] ?? null;
                $problem_status = $request['problem_status'] ?? null;
                $current_phase = $request['current_phase'] ?? null;
                $subcategory = $request['subcategory'] ?? null;
                $problem_type = $request['problem_type'] ?? null;
                $circle_name = $request['location_full_name'] ?? null;
                $ci = $request['ci'] ?? null;
                $affected_item = $request['affected_item'] ?? null;
                $service_impact = $request['service_impact'] ?? '';
                $alarm_id  = $request['alarm_id'] ?? null;
                $affected_object = $request['affected_object'] ?? null;
                $relate_child = $request['relate_child'] ?? null;
                $child_incidents = $request['child_incidents'] ?? null;
                $child_ci = $request['child_ci'] ?? null;
                $disassociated_childs = $request['disassociated_childs'] ?? null;
                $unlink_child = $request['unlink_child'] ?? null;
                $first_resolve_rfo_time = $request['first_resolve_rfo_time'] ?? null;
                $actual_rfo_time = $request['actual_rfo_time'] ?? null;
                $rca_name = $request['rca_name'] ?? null;
                $assignment_type = $request['assignment_type'] ?? null;
                $boo_vendor = $request['boo_vendor'] ?? null;
                $rca_sms = $request['rca_sms'] ?? null;
                $specific_problem = $request['specific_problem'] ?? null;
                $impact_sms = $request['impact_sms'] ?? null;
                $secondary_assignment_group = $request['secondary_assignment_group'] ?? null;
                $issue_content = $request['issue_content'] ?? null;
                $remarks_sms = $request['remarks_sms'] ?? null;
                $initial_impact = $request['initial_impact'] ?? null;
                $related_logical_name = $request['related_logical_name'] ?? null;
                $room = $request['room'] ?? null;
                $floor = $request['floor'] ?? null;
                $layer_rate = $request['floor'] ?? null;
                $route_owner = $request['route_owner'] ?? null;
                $ticket_owner = $request['ticket_owner'] ?? null;
                $zone = $request['zone'] ?? null;
                $region = $request['region'] ?? null;
                $subtype = $request['subtype'] ?? null;
                $site = $request['site'] ?? null;
                $incident_update = $request['incident_update'] ?? null;
                $opened_by = $request['opened_by'] ?? null;
                $updated_by = $request['updated_by'] ?? null;
                $related_ci_name = $request['related_ci_name'] ?? null;
                $resolved_time = $request['resolved_time'] ?? null;
                $prev_update_time = $request['prev_update_time'] ?? null;
                $downtime_end = $request['downtime_end'] ?? null;
                $record_update_time = $request['record_update_time'] ?? null;
                $MTX_NSSID = $request['nss_id'] ?? null;


                $category = strtolower($category);
                $subcategory = strtolower($subcategory);
                $subtype = strtolower($subtype);
                $status = strtolower($status);
                $problem_status = strtolower($problem_status);

                $message = '';

                $priority_by_p = '';
                if (strpos($priority_code, 'P1') !== false) {
                    $priority_by_p = 'P1';
                } elseif (strpos($priority_code, 'P2') !== false) {
                    $priority_by_p = 'P2';
                } elseif (strpos($priority_code, 'P3') !== false) {
                    $priority_by_p = 'P3';
                } elseif (strpos($priority_code, 'P4') !== false) {
                    $priority_by_p = 'P4';
                } elseif (strpos($priority_code, 'P5') !== false) {
                    $priority_by_p = 'P5';
                }

                if ($rca_name == 'EXTERNAL ALARM') {
                    $rca_name = $impact_sms;
                }


                $closed_status_array = array('closed', 'resolved', 'close', 'resolve');
                $open_status_array = array('sec assign', 'open', 'assign');

                $res_closure = false;

                $resolution_mtx = 'Auto Resolved';
                $resolution_bss = 'AUTO CLOSED';


                switch ($category) {
                    case 'bss':
                        $domain = 'BSS';
                        break;

                    case 'nss':
                        $domain = 'MTX';
                        break;
                    default:
                        $domain = "{$category}";
                        break;
                }


                if (strpos($resolution, $resolution_mtx) !== false || strpos($resolution, $resolution_bss) !== false) {

                    $res_closure = true;

                    Log::channel('mtxinfra')->debug("RESOLUTION TEXT + HPSM TT " . $resolution . " + " . $number);
                }

                $issue_content = strtolower($issue_content);



                /***************** NSS TT Creation*******************/


                try {

                    //Filter-1
                    if ($category == "nss") { // Filter-1 i.e. Category

                        Log::channel('mtxinfra')->debug("====NSS Filter1 i.e Category: NSS, HPSMTT: {$number}");

                        // Filter-2 
                        if (str_contains($issue_content, "external alarm") || $subcategory == "nss_infra") {

                            Log::channel('mtxinfra')->debug("====NSS Filter2,  HPSMTT: {$number}");


                            //Filter-3
                            if (
                                !str_contains(strtolower($rca_name), 'mains') &&
                                !str_contains(strtolower($rca_name), 'rectifier') &&
                                !str_contains(strtolower($rca_name), 'dg1 on load') &&
                                !str_contains(strtolower($rca_name), 'load on dg') &&
                                !str_contains(strtolower($rca_name), 'dg2 on load') &&
                                !str_contains(strtolower($rca_name), 'test')

                            ) {

                                Log::channel('mtxinfra')->debug("====NSS Filter3, ==== HPSMTT: {$number}");

                                $ifExists = MTX_Alarm::where('MTX_HPSM_TT', $number)->first();
                                $alarm = new MTX_Alarm;

                                if (strtolower($vendor) == 'vertive') {

                                    $rca_name = $problem_type;
                                }

                                if ($ifExists) {

                                    Log::channel('mtxinfra')->debug("ACTION: UPDATE, HPSMTT: {$number}, CATEGORY: {$category}, VENDOR: {$vendor}, STATUS: {$status}, RESOLUTION: {$resolution}, Issue_Content: {$issue_content}");


                                    if (in_array($status, $closed_status_array) || in_array($problem_status, $closed_status_array) || $res_closure || in_array($status, $open_status_array)) {


                                        $result = $this->updateHpsmAutoTT($filePath, $ifExists, $downtime_start, $downtime_end, $prev_update_time, $resolved_time, $incident_update, $impact_sms, $boo_vendor, $status, $rca_name, $category, $subcategory, $zone, $circle_name, $site, $open_time, $brief_description, $number, $logical_name, $problem_status, $secondary_assignment_group, $record_update_time, $MTX_NSSID);

                                        if ($result) {

                                            $this->sendMailForTTStatus($priority_code, $secondary_assignment_group, $subtype, $zone, $number, $circle_name, $open_time, $priority_code, $vendor, '', $specific_problem, $logical_name, $MTX_NSSID ?? null, $domain, $status, $category, $brief_description, $downtime_start, $subcategory);
                                        }
                                    }
                                } else {

                                    Log::channel('mtxinfra')->debug("ACTION: CREATION, HPSMTT: {$number}, CATEGORY: {$category}, VENDOR: {$vendor}, STATUS: {$status}, RESOLUTION: {$resolution}, Issue_Content: {$issue_content}");

                                    if (in_array($status, $open_status_array) || in_array($problem_status, $open_status_array)) {

                                        $rca_name = $problem_type;

                                        $result = $this->createHpsmAutoTT($destinationSuccessFolder, $filePath, $res_closure, $number, $open_time, $downtime_start, $vendor, $circle_name, $zone, $region, $domain, $site, $priority_code, $alarm_id, $logical_name, $specific_problem, $brief_description, $service_impact, $initial_impact, $update_action, $impact_sms, $prev_update_time, $downtime_end, $resolved_time, $closing_comments, $affected_item, $category, $rca_sms, $rca_name, $resolution, $issue_content, $remarks_sms, $subcategory, $problem_type, $severity, $opened_by, $updated_by, $priority_by_p, $subtype, $json_rcvd_time, $boo_vendor, $secondary_assignment_group, $record_update_time, $MTX_NSSID);
                                    } else {

                                        $remark = "TT Not exists in DB and comes with Status: {$status}";

                                        $this->FileBasedErrorBucket($number, $open_time, $downtime_end, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark, $MTX_NSSID);
                                    }
                                }
                            } else { // Error Log

                                Log::channel('mtxinfra')->debug("====NSS Filter3 ELSE ==== HPSMTT: {$number}");

                                $remark = 'MAINS Fail,LOAD ON DG &  RECTIFIER FAIL Alarm is excluded!';

                                $this->FileBasedErrorBucket($number, $open_time, $downtime_end, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark, $MTX_NSSID);
                            }
                        } else { // Error Log


                            $remark = 'Prime Filter(External Alarm) is not Found!';
                            $this->FileBasedErrorBucket($number, $open_time, $downtime_end, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark, $MTX_NSSID);
                        }
                    }
                } catch (\Throwable $th) {

                    Log::channel('mtxinfra')->debug("NSS TT CREATION ERROR" . $th->getMessage());
                }



                /*.............. BSS TT Creation........................*/
                /*try{

                    $result = false;

                    if($category == "bss"){

                        if($subcategory == "bss-infra"){

                            $ifExists = MTX_Alarm::where('MTX_HPSM_TT', $number)->first();
                           
                            if(in_array($subtype,['bsc','bsc_nokia','rnc','bts','enodeb','sran'])){

                                if($ifExists) {

                                    $result = $this->updateHpsmAutoTT($filePath, $ifExists, $downtime_start, $downtime_end, $prev_update_time, $resolved_time, $incident_update,$impact_sms,$boo_vendor,$status,$rca_name,$category,$subcategory,$zone,$circle_name,$site,$open_time,$brief_description,$number,$logical_name,$problem_status,$secondary_assignment_group,$record_update_time,$MTX_NSSID);


                                    if($result){

                                        $this->sendMailForTTStatus($priority_code, $secondary_assignment_group, $subtype, $zone, $number, $circle_name, $open_time, $priority_code, $vendor, '', $specific_problem, $logical_name, $MTX_NSSID ?? null, $domain, $status,$category,$brief_description,$downtime_start,$subcategory);

                                        $this->liveUpdateRecord($number,$status,$category,$subcategory,$subtype,'close');

                                    }
                                   
                                }else{

                                    if(in_array($status, $open_status_array) || in_array($problem_status, $open_status_array)) {

                                        if ($subtype == 'bts' || $subtype == 'enodeb' || $subtype=='sran') { 

                                            $BSS_BTS_ALARM = Esclation::where('NSS_ID', $MTX_NSSID)->first();

                                            if ($BSS_BTS_ALARM !== null) {

                                                Log::channel('mtxinfra')->debug("BTS ALARM Created for NSSID :{$MTX_NSSID}");

                                                $result = $this->createHpsmAutoTT($destinationSuccessFolder, $filePath, $res_closure, $number, $open_time, $downtime_start, $vendor, $circle_name, $zone, $region, $domain, $site, $priority_code, $alarm_id, $logical_name, $specific_problem, $brief_description, $service_impact, $initial_impact, $update_action, $impact_sms, $prev_update_time, $downtime_end, $resolved_time, $closing_comments, $affected_item, $category, $rca_sms, $rca_name, $resolution, $issue_content, $remarks_sms, $subcategory, $problem_type, $severity, $opened_by, $updated_by, $priority_by_p,$subtype, $json_rcvd_time,$boo_vendor,$secondary_assignment_group,$record_update_time,$MTX_NSSID);

                                            }else{

                                                $remark = 'NSSID does not exist in EM';

                                                Log::channel('mtxinfra')->debug("NSSID: {$MTX_NSSID} does not exist in EM");
                                                
                                                $this->FileBasedErrorBucket($number, $open_time, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark,$MTX_NSSID);
                                            }
                                        }else{

                                            $result=$this->createHpsmAutoTT($destinationSuccessFolder, $filePath, $res_closure, $number, $open_time, $downtime_start, $vendor, $circle_name, $zone, $region, $domain, $site, $priority_code, $alarm_id, $logical_name, $specific_problem, $brief_description, $service_impact, $initial_impact, $update_action, $impact_sms, $prev_update_time, $downtime_end, $resolved_time, $closing_comments, $affected_item, $category, $rca_sms, $rca_name, $resolution, $issue_content, $remarks_sms, $subcategory, $problem_type, $severity, $opened_by, $updated_by, $priority_by_p,$subtype, $json_rcvd_time,$boo_vendor,$secondary_assignment_group,$record_update_time,$MTX_NSSID);

                                        }        

                                        if($result){

                                            $this->sendMailForTTStatus($priority_code, $secondary_assignment_group, $subtype, $zone, $number, $circle_name, $open_time, $priority_code, $vendor, '', $specific_problem, $logical_name, $MTX_NSSID ?? null, $domain, $status,$category,$brief_description,$downtime_start,$subcategory);
                                            
                                            $this->liveUpdateRecord($number,$status,$category,$subcategory,$subtype,'open');

                                        }

                                    }else{

                                        $remark = "TT Not exists in DB and comes with Status: {$status}";
                                        $this->FileBasedErrorBucket($number, $open_time, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark,$MTX_NSSID);

                                    }
                                }
                            }else{

                                $remark = "Subtype ({$subtype}) not accepted";

                                Log::channel('mtxinfra')->debug("BSS TT Subtype: {$subtype} not accepted");

                                $this->FileBasedErrorBucket($number, $open_time, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark,$MTX_NSSID);

                                if (file_exists($filePath)) {

                                    unlink($filePath);
                                }
                            }
                        }else{


                            $remark = "SubCategory ({$subcategory}) not accepted";

                            Log::channel('mtxinfra')->debug("BSS TT Subcategory: {$subcategory} not accepted");

                            $this->FileBasedErrorBucket($number, $open_time, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark,$MTX_NSSID);

                            if (file_exists($filePath)) {

                                unlink($filePath);
                            }

                        }
                    }

                }catch(\Throwable $th){
                    
                    Log::channel('mtxinfra')->debug("BSS TT CREATION ERROR".$th->getMessage());
                    
                }*/


                try {

                    $result = false;

                    if ($category == "bss" && $subcategory == "bss-infra") {

                        $ifExists = MTX_Alarm::where('MTX_HPSM_TT', $number)->first();

                        if ($ifExists) {

                            $result = $this->updateHpsmAutoTT($filePath, $ifExists, $downtime_start, $downtime_end, $prev_update_time, $resolved_time, $incident_update, $impact_sms, $boo_vendor, $status, $rca_name, $category, $subcategory, $zone, $circle_name, $site, $open_time, $brief_description, $number, $logical_name, $problem_status, $secondary_assignment_group, $record_update_time, $MTX_NSSID);

                            if ($result) {

                                $this->sendMailForTTStatus($priority_code, $secondary_assignment_group, $subtype, $zone, $number, $circle_name, $open_time, $priority_code, $vendor, '', $specific_problem, $logical_name, $MTX_NSSID ?? null, $domain, $status, $category, $brief_description, $downtime_start, $subcategory);
                            }
                        } else {


                            if (in_array($status, $open_status_array) || in_array($problem_status, $open_status_array)) {

                                if (in_array($subtype, ['bsc', 'bsc_nokia', 'rnc'])) {

                                    Log::channel('mtxinfra')->debug("Subtype {$subtype} allowed without EM check for NSSID: {$MTX_NSSID}");

                                    $result = $this->createHpsmAutoTT(
                                        $destinationSuccessFolder,
                                        $filePath,
                                        $res_closure,
                                        $number,
                                        $open_time,
                                        $downtime_start,
                                        $vendor,
                                        $circle_name,
                                        $zone,
                                        $region,
                                        $domain,
                                        $site,
                                        $priority_code,
                                        $alarm_id,
                                        $logical_name,
                                        $specific_problem,
                                        $brief_description,
                                        $service_impact,
                                        $initial_impact,
                                        $update_action,
                                        $impact_sms,
                                        $prev_update_time,
                                        $downtime_end,
                                        $resolved_time,
                                        $closing_comments,
                                        $affected_item,
                                        $category,
                                        $rca_sms,
                                        $rca_name,
                                        $resolution,
                                        $issue_content,
                                        $remarks_sms,
                                        $subcategory,
                                        $problem_type,
                                        $severity,
                                        $opened_by,
                                        $updated_by,
                                        $priority_by_p,
                                        $subtype,
                                        $json_rcvd_time,
                                        $boo_vendor,
                                        $secondary_assignment_group,
                                        $record_update_time,
                                        $MTX_NSSID
                                    );
                                } else {

                                    $BSS_BTS_ALARM = Esclation::where('NSS_ID', $MTX_NSSID)->first();

                                    if ($BSS_BTS_ALARM !== null) {

                                        Log::channel('mtxinfra')->debug("BTS ALARM Created for NSSID :{$MTX_NSSID}");

                                        $result = $this->createHpsmAutoTT(
                                            $destinationSuccessFolder,
                                            $filePath,
                                            $res_closure,
                                            $number,
                                            $open_time,
                                            $downtime_start,
                                            $vendor,
                                            $circle_name,
                                            $zone,
                                            $region,
                                            $domain,
                                            $site,
                                            $priority_code,
                                            $alarm_id,
                                            $logical_name,
                                            $specific_problem,
                                            $brief_description,
                                            $service_impact,
                                            $initial_impact,
                                            $update_action,
                                            $impact_sms,
                                            $prev_update_time,
                                            $downtime_end,
                                            $resolved_time,
                                            $closing_comments,
                                            $affected_item,
                                            $category,
                                            $rca_sms,
                                            $rca_name,
                                            $resolution,
                                            $issue_content,
                                            $remarks_sms,
                                            $subcategory,
                                            $problem_type,
                                            $severity,
                                            $opened_by,
                                            $updated_by,
                                            $priority_by_p,
                                            $subtype,
                                            $json_rcvd_time,
                                            $boo_vendor,
                                            $secondary_assignment_group,
                                            $record_update_time,
                                            $MTX_NSSID
                                        );
                                    } else {

                                        $remark = 'NSSID does not exist in EM';

                                        Log::channel('mtxinfra')->debug("NSSID: {$MTX_NSSID} does not exist in EM");

                                        $this->FileBasedErrorBucket(
                                            $number,
                                            $open_time,
                                            $downtime_end,
                                            $downtime_start,
                                            $vendor,
                                            $circle_name,
                                            $logical_name,
                                            $category,
                                            $subcategory,
                                            $subtype,
                                            $priority_code,
                                            $rca_name,
                                            $resolution,
                                            $issue_content,
                                            $filePath,
                                            $remark,
                                            $MTX_NSSID
                                        );
                                    }
                                }

                                if ($result) {

                                    $this->sendMailForTTStatus(
                                        $priority_code,
                                        $secondary_assignment_group,
                                        $subtype,
                                        $zone,
                                        $number,
                                        $circle_name,
                                        $open_time,
                                        $priority_code,
                                        $vendor,
                                        '',
                                        $specific_problem,
                                        $logical_name,
                                        $MTX_NSSID ?? null,
                                        $domain,
                                        $status,
                                        $category,
                                        $brief_description,
                                        $downtime_start,
                                        $subcategory
                                    );
                                }
                            } else {
                                $remark = "TT Not exists in DB and comes with Status: {$status}";
                                $this->FileBasedErrorBucket(
                                    $number,
                                    $open_time,
                                    $downtime_end,
                                    $downtime_start,
                                    $vendor,
                                    $circle_name,
                                    $logical_name,
                                    $category,
                                    $subcategory,
                                    $subtype,
                                    $priority_code,
                                    $rca_name,
                                    $resolution,
                                    $issue_content,
                                    $filePath,
                                    $remark,
                                    $MTX_NSSID
                                );
                            }
                        }
                    } else {

                        $remark = "SubCategory ({$subcategory}) not accepted";

                        Log::channel('mtxinfra')->debug("BSS TT Subcategory: {$subcategory} not accepted");

                        $this->FileBasedErrorBucket($number, $open_time, $downtime_end, $downtime_start, $vendor, $circle_name, $logical_name, $category, $subcategory, $subtype, $priority_code, $rca_name, $resolution, $issue_content, $filePath, $remark, $MTX_NSSID);

                        if (file_exists($filePath)) {
                            unlink($filePath);
                        }
                    }
                } catch (\Throwable $th) {
                    Log::channel('mtxinfra')->debug("BSS TT CREATION ERROR === " . $th->getMessage());
                }

                echo "Current iterator======" . $iterator++ . " File Path : " . $filePath . "<br>";
            }
        } catch (\Throwable $th) {

            Log::channel('mtxinfra')->debug("Read JSON Catch Block Error>>>>>>>>>>>>>");

            Log::channel('mtxinfra')->debug($th->getMessage());
        }
    }


    public function updateBunchTTLast3Days()
    {
        $alarms = MTX_Alarm::where('CREATED_AT', '>=', Carbon::now('Asia/Kolkata')->subDays(3))
            ->where('CATEGORY', 'nss')
            ->where(function ($q) {
                $q->where('RCA_NAME', 'like', '%PAC FAIL%')
                  ->orWhere('RCA_NAME', 'like', '%PAC INPUT FAIL%');
            })
            ->orderBy('CREATED_AT', 'asc')
            ->get();
    
        $updateCount = 0;
    
        $groups = [];
    
        foreach ($alarms as $alarm) {
    
            // 🔥 create group key (NODE + CIRCLE + 5 min bucket)
            $time = Carbon::parse($alarm->CREATED_AT);
            $bucket = $time->copy()->minute(floor($time->minute / 5) * 5)->format('Y-m-d H:i');
    
            $key = $alarm->MTX_NODE_NAME . '_' . $alarm->SPAN_CIRCLE_OWNER . '_' . $bucket;
    
            $groups[$key][] = $alarm;
        }
    
        foreach ($groups as $group) {
    
            $isFirst = true;
    
            foreach ($group as $alarm) {
    
                $status = $isFirst ? 'NO' : 'YES';
    
                MTX_Alarm::where('id', $alarm->id)
                    ->update(['IS_BUNCH_TT' => $status]);
    
                $isFirst = false;
                $updateCount++;
            }
        }
    
        return [
            'message' => 'Bunch TT fixed with proper grouping logic',
            'updated_records' => $updateCount
        ];
    }
}

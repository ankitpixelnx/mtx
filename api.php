<?php


use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Dashboard\DashboardController;
use App\Http\Controllers\Api\Dashboard\DashboardApiAllDomainsController;
use App\Http\Controllers\Api\Dashboard\DashboardMTXInfraApiController;
use App\Http\Controllers\Api\UserMaster\UserMasterController;
use App\Http\Controllers\Api\Profile\ProfileController;
use App\Http\Controllers\Api\NetworkMaster\SpanController;
use App\Http\Controllers\Api\UserMaster\DomainController;
use App\Http\Controllers\Api\UserMaster\SubDomainController;
use App\Http\Controllers\Api\EmailMaster\EscalationMatrixController;
use App\Http\Controllers\Api\EmailMaster\EmailController;
use App\Http\Controllers\Api\OpenTT\MTXTTController;
use App\Http\Controllers\Api\OpenSDTT\OpenSDTTController;
use App\Http\Controllers\Api\CallFeedbackController;
use App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController;
use App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTTestV3Controller;
use App\Http\Controllers\Api\OpenSDTT\HpsmSyncController;
use App\Http\Controllers\Api\Reports\SLAController;
use App\Http\Controllers\Api\OpenTT\NewOpenTTController;
use App\Http\Controllers\Api\OpenTT\DevTTController;
use App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController;
use App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTTestController;
use App\Http\Controllers\Api\OpenTT\P1P2OpenTTController;
use App\Http\Controllers\Api\Reports\DailyMailReportController;
use App\Http\Controllers\Api\SystemSettings\SystemToolsApiController;
use App\Http\Controllers\Api\SystemSettings\SystemLoadController;
use App\Http\Controllers\Api\Reports\DailyTTReportController;
use App\Http\Controllers\Api\Reports\TestReportController;
use App\Http\Controllers\Api\Reports\SLAControllerDummy;
use App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTControllerDummy;
use Illuminate\Support\Facades\Artisan;
use App\Http\Controllers\Api\Reports\DailyTTReportControllerDummy;
use App\Http\Controllers\Api\Reports\{NonHubSLAController, CXXSummaryController};




Route::get('/cls', function () {


    Artisan::call('cache:clear');
    Artisan::call('optimize');
    Artisan::call('route:cache');
    Artisan::call('route:clear');
    Artisan::call('view:clear');
    Artisan::call('config:clear');
    Artisan::call('config:cache');

    // dd(Artisan::output());

    return "<h1>✅ MTX API All Laravel Caches Cleared Successfully!</h1>";
});



Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

Route::any('/report/mutecall/{call_history_id?}', 'App\Http\Controllers\Api\Reports\SLAController@reportMutecall');

Route::get('/check-sla-report', 'App\Http\Controllers\Api\Reports\SLAController@checkReportSLA');



Route::group(['prefix' => 'auth'], function ($router) {

    Route::match(['get', 'post'], '/nssid-alarm-trends/report', 'App\Http\Controllers\Api\Reports\ReportController@getNSSIDwiseAlarmTrends');
    Route::match(['get', 'post'], '/sleeping-sites/report', 'App\Http\Controllers\Api\Reports\ReportController@sleepingSiteReport');
    Route::match(['get', 'post'], '/alarm-call-history/report', 'App\Http\Controllers\Api\Reports\ReportController@alarmCallHistoryReport');
    Route::any('/export/site-type-count-by-circle', 'App\Http\Controllers\Api\Reports\ReportController@exportSiteTypeCountByCircleReport');
    Route::any('/sendE2ECsv2', 'App\Http\Controllers\Api\Reports\ReportController@sendE2ECsv2');

    Route::match(['get', 'post'], '/site-type-count-by-circle/report', 'App\Http\Controllers\Api\Reports\ReportController@siteTypeCountByCircleReport');
    Route::any('/export/nssid-alarm-trends', 'App\Http\Controllers\Api\Reports\ReportController@exportNSSIDwiseAlarmReport');
    Route::any('/export/alarm-call-history', 'App\Http\Controllers\Api\Reports\ReportController@exportAlarmCallHistory');
    Route::any('/export/sleeping-sites', 'App\Http\Controllers\Api\Reports\ReportController@exportSleepingSiteReport');
    Route::match(['get', 'post'], '/send-email', 'App\Http\Controllers\Api\EmailMaster\EmailController@sendEmail');


    Route::post('/login', 'App\Http\Controllers\Api\Auth\AuthController@login');
    Route::post('/change-password', 'App\Http\Controllers\Api\Auth\AuthController@changePassword');
    Route::post('/forgot-password', 'App\Http\Controllers\Api\Auth\AuthController@resetPassword');

    // profile
    Route::get('/get-profile/{USER_ID}', 'App\Http\Controllers\Api\Profile\ProfileController@getDetailsProfile');
    Route::post('/update-profile/{USER_ID}', 'App\Http\Controllers\Api\Profile\ProfileController@getDetailsProfile');


    // dashboard
    Route::any('/dashboard', 'App\Http\Controllers\Api\Dashboard\DashboardController@getDashboardDetails');
    Route::post('/server-list', 'App\Http\Controllers\Api\Dashboard\DashboardController@getServerListDetails');

    Route::any('/dashboard-all-domains/{cat?}', 'App\Http\Controllers\Api\Dashboard\DashboardMTXInfraApiController@getAllDomainsDashboardDetails');

    Route::any('/map-dashboard-all-domains/{cat?}', 'App\Http\Controllers\Api\Dashboard\MapDashboardMTXInfraApiController@getAllDomainsMapDashboardDetails');
    Route::any('/analytics-data-dashboard/{cat?}', 'App\Http\Controllers\Api\Dashboard\MapDashboardMTXInfraApiController@getAnalyticsDetails');
    Route::any('/analytics/export/{startDate?}/{endDate?}', 'App\Http\Controllers\Api\Dashboard\MapDashboardMTXInfraApiController@exportAnalyticsDetails');
    Route::any('/alarm-view-dashboard/{cat?}/{circle?}/{type?}', 'App\Http\Controllers\Api\Dashboard\MapDashboardMTXInfraApiController@getAlarmViewDetails');
    Route::any('/circle-view-dashboard/{cat?}/{circle?}', 'App\Http\Controllers\Api\Dashboard\MapDashboardMTXInfraApiController@getCircleViewDetails');

    Route::any('/circle-view-export/{circle?}/{startDate?}/{endDate?}', 'App\Http\Controllers\Api\Dashboard\MapDashboardMTXInfraApiController@exportCircleView');
    Route::any('/get-circle-data-count', 'App\Http\Controllers\Api\Dashboard\MapDashboardMTXInfraApiController@getCircleDataCounts');
    Route::any('/get-circle-data-count-test', 'App\Http\Controllers\Api\Dashboard\MapDashboardMTXInfraApiController@getCircleDataCountTest');
    Route::any('/get-circle-graph-data-counts', 'App\Http\Controllers\Api\Dashboard\MapDashboardMTXInfraApiController@getGraphDataCount');

    Route::match(['get', 'post'], '/configured-alarms/{domain?}', 'App\Http\Controllers\Api\Dashboard\MapDashboardMTXInfraApiController@configuredAlarms');


    Route::any('/add-tt', [NewOpenTTController::class, 'addAlarm']);

    Route::post('/update-tt', 'App\Http\Controllers\Api\OpenTT\OpenTTController@updateOpenTTAlarm');


    Route::post('/get-update-tt', 'App\Http\Controllers\Api\OpenTT\OpenTTController@getDetailsupdateAlarm');


    Route::post('/get-tt-list', 'App\Http\Controllers\Api\OpenTT\OpenTTController@getAllOpenTT');

    Route::any('/get-update-tt-list/{cat?}/{page?}/{limit?}', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@OpenUpdateAlarmList');

    Route::any('/get-update-tt-list-nss/{page?}/{limit?}', 'App\Http\Controllers\Api\OpenTT\OpenTTController@updateAlarmListNss');

    Route::any('/get-single-tt/{tt_id}', 'App\Http\Controllers\Api\OpenTT\OpenTTController@getSingleOpenTT');

    Route::any('/get-close-tt-list/{cat?}/{page?}/{limit?}', [OpenUpdateClosedTTController::class, 'getCloseTTList']);

    //get overall TT
    Route::any('/get-overall-tt-list/{cat?}/{page?}/{limit?}', [OpenUpdateClosedTTController::class, 'getOverAllTT']);


    Route::any('/get-close-tt-list-test/{cat?}/{page?}/{limit?}', [OpenUpdateClosedTTTestController::class, 'getCloseTTList']);

    Route::any('/get-e2eintegration/{page?}/{limit?}', [OpenUpdateClosedTTController::class, 'getE2eintegration']);


    Route::any(
        '/get-single-tt-details',
        'App\Http\Controllers\Api\OpenTT\OpenTTController@getSingleTTDetails'
    );


    Route::any('/open-smartdesk-call/{cat?}/{page?}/{limit?}', 'App\Http\Controllers\Api\OpenSDTT\OpenSDTTController@getAllOpenSDTT');

    /*................All Domains Smart Call..........................
    ..................................................................*/

    Route::any('/all-domains-smartdesk-call/{cat?}/{page?}/{limit?}', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@getAllOpenSDTT');


    Route::any('/cxx-all-domains-smartdesk-call/{cat?}/{page?}/{limit?}', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@cxxgetAllOpenSDTT');


    Route::any('/cxx-all-domains-smartdesk-call-demo/{cat?}/{page?}/{limit?}', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@cxxgetAllOpenSDTTDemo');


    Route::any('/smart-call-specific-event/{cat?}/{page?}/{limit?}', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@smartCallSpecificEvent');


    Route::any('/smartdesk-call-all-circles/{cat?}/{page?}/{limit?}', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@getAllOpenSDTTAllCircles');


    Route::any('/test-dashboard/{cat?}', 'App\Http\Controllers\Api\Dashboard\TestDashboardApiController@getMapDashboardDetails');

    Route::any('/test-all-domains-smartdesk-call/{cat?}/{page?}/{limit?}', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@TestgetAllOpenSDTT');

    Route::any('/test-all-domains-smartdesk-call-v3/{cat?}/{page?}/{limit?}', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTTestV3Controller@TestgetAllOpenSDTTV3');
    Route::any('/get-child-alarm-list-api-v1', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTTestV3Controller@getChildAlarmListAPI');
    Route::any('/get-child-alarm-list-api', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@getChildAlarmListAPI');

    Route::any('/just-spoke', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@justSpoke');
    // Route::any('/add-agent-number', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@addAgentNumber');
    Route::any('/update-agent-number', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@updateAgentNumber');
    Route::any('/check-agent-number', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@checkAgentNumber');
    Route::any('/check-agent-status', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@checkAgentStatus');


    // Team APIs
    Route::get('/team/list', 'App\Http\Controllers\Api\UserMaster\TeamController@getTeamList');
    Route::any('/team/add', 'App\Http\Controllers\Api\UserMaster\TeamController@getTeamList');
    Route::any('/team/delete', 'App\Http\Controllers\Api\UserMaster\TeamController@getTeamList');
    Route::any('/team/delete', 'App\Http\Controllers\Api\UserMaster\TeamController@getTeamList');

    // Role APIs
    Route::get('/role/list', 'App\Http\Controllers\Api\UserMaster\RoleController@getRoleList');
    Route::any('/role/add', 'App\Http\Controllers\Api\UserMaster\RoleController@getRoleList');
    Route::any('/role/delete', 'App\Http\Controllers\Api\UserMaster\RoleController@getRoleList');


    // network APIs
    Route::get('/network/list', 'App\Http\Controllers\Api\UserMaster\NetworkController@getNetworkList');
    Route::any('/network/add', 'App\Http\Controllers\Api\UserMaster\NetworkController@getNetworkList');
    Route::any('/network/delete', 'App\Http\Controllers\Api\UserMaster\NetworkController@getNetworkList');


    // circle APIs
    Route::get('/circle/list', 'App\Http\Controllers\Api\UserMaster\CircleController@getCircleList');
    Route::any('/circle/add', 'App\Http\Controllers\Api\UserMaster\CircleController@getCircleList');
    Route::any('/circle/delete', 'App\Http\Controllers\Api\UserMaster\CircleController@getCircleList');




    // domain APIs
    Route::get('/domain/list', 'App\Http\Controllers\Api\UserMaster\DomainController@getDomainList');
    Route::any('/domain/add', 'App\Http\Controllers\Api\UserMaster\DomainController@getDomainList');
    Route::any('/domain/delete', 'App\Http\Controllers\Api\UserMaster\DomainController@getDomainList');

    // domain APIs
    Route::get('/sub-domain/list', 'App\Http\Controllers\Api\UserMaster\SubDomainController@getSubDomainList');
    Route::any('/sub-domain/add', 'App\Http\Controllers\Api\UserMaster\SubDomainController@getSubDomainList');
    Route::any('/sub-domain/delete', 'App\Http\Controllers\Api\UserMaster\SubDomainController@getSubDomainList');

    // Service Provider APIs
    Route::get('/service-provider/list', 'App\Http\Controllers\Api\UserMaster\UserMasterController@getServiceProviderList');
    Route::post('/service-provider/status', 'App\Http\Controllers\Api\UserMaster\UserMasterController@updateServiceProviderStatus');

    // User Master APIs
    Route::any('/user/list', 'App\Http\Controllers\Api\UserMaster\UserMasterController@getUserList');
    Route::any('/add-user', 'App\Http\Controllers\Api\UserMaster\UserMasterController@addUser');
    Route::any('/get-add-user', 'App\Http\Controllers\Api\UserMaster\UserMasterController@getAddUser');
    Route::any('/get-update-user/{user_id}', 'App\Http\Controllers\Api\UserMaster\UserMasterController@getUpdateUser');
    Route::any('/update-user', 'App\Http\Controllers\Api\UserMaster\UserMasterController@updateUser');
    Route::any('/delete-user', 'App\Http\Controllers\Api\UserMaster\UserMasterController@deleteUser');

    // Span APIs
    Route::get('/span/list', 'App\Http\Controllers\Api\NetworkMaster\SpanController@span');


    Route::get('/nss/list', 'App\Http\Controllers\Api\NetworkMaster\SpanController@nss');
    Route::post('/nss/add', 'App\Http\Controllers\Api\NetworkMaster\SpanController@nss');
    Route::post('/nss/update', 'App\Http\Controllers\Api\NetworkMaster\SpanController@nss');


    Route::post('/nss/status/change', 'App\Http\Controllers\Api\NetworkMaster\SpanController@nssStatusChange');
    Route::post('/span/add', 'App\Http\Controllers\Api\NetworkMaster\SpanController@addSpan');
    Route::post('/span/delete', 'App\Http\Controllers\Api\NetworkMaster\SpanController@deleteSpan');
    Route::post('/span/update/{span_id}', 'App\Http\Controllers\Api\NetworkMaster\SpanController@updateSpan');
    Route::post('/span/bulk/upload', 'App\Http\Controllers\Api\NetworkMaster\SpanController@bulkUploadSpan');

    Route::get('/voxid/list', 'App\Http\Controllers\Api\NetworkMaster\VoxidController@voxid');
    Route::post('/voxid/add', 'App\Http\Controllers\Api\NetworkMaster\VoxidController@addVoxid');
    Route::post('/voxid/delete', 'App\Http\Controllers\Api\NetworkMaster\VoxidController@deleteVoxid');
    Route::post('/voxid/update/{voxid_id}', 'App\Http\Controllers\Api\NetworkMaster\VoxidController@addVoxid');

    // Esclation APIs
    Route::any('/esclation', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@esclation');
    Route::post('/esclation/add', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@esclation');
    Route::post('/esclation/delete', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@esclation');
    Route::post('/esclation/update', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@esclation');
    // EsclationCXX APIs
    Route::any('/esclationCXX', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@esclationCXX');
    Route::post('/esclationCXX/add', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@esclationCXX');
    Route::post('/esclationCXX/delete', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@esclationCXX');
    Route::post('/esclationCXX/update', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@esclationCXX');
    Route::post('/import/esclationCXX', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@importEsclationCXX');



    Route::get('/export/esclation/{cat?}', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@exportEsclation');
    Route::get('/export/infra-master', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@exportInfraMaster');

    //export esclation cxx
    Route::get('/export/esclationCXX/{cat?}', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@exportEsclationCXX');
    Route::get('/export/infra-master', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@exportInfraMasterCXX');

    Route::post('/import/esclation', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@importEsclation');
    //import exclation cxx
    Route::post('/import/esclationCXX', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@importEsclationCXX');


    Route::any('/esclation/search/{page?}', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@esclationSearch');
    //cxx search
    Route::any('/esclationCXX/search/{page?}', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@esclationSearchCXX');

    Route::any('/bulk/esclation', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@bulkEsclationUpdate');

    //cxx data
    Route::any('/infra/cxx-data-list', [OpenUpdateClosedTTController::class, 'cxxInfraData']);
    Route::any('/infra/cxx-data-store', [OpenUpdateClosedTTController::class, 'storeCxxInfraData']);
    Route::any('/infra/cxx-data-update', [OpenUpdateClosedTTController::class, 'updateCxxInfraData']);


    Route::any('/zone/cxx-zone-list', [OpenUpdateClosedTTController::class, 'cxxZoneData']);
    Route::any('/zone/cxx-zone-store', [OpenUpdateClosedTTController::class, 'storeCxxZoneData']);
    Route::any('/zone/cxx-zone-update', [OpenUpdateClosedTTController::class, 'updateCxxZoneData']);

    // Mail list
    Route::any('/mailing/list', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@mailingList');

    Route::any('/event/timeline/{cat?}/{page?}/{limit?}/', 'App\Http\Controllers\Api\Reports\SLAController@eventTimeline');

    Route::any('/daily-auto-mail/getBSSAlarmHourlyFlowSummary', 'App\Http\Controllers\Api\Reports\TestReportController@getBSSAlarmHourlyFlowSummary');

    Route::any('/daily-auto-mail/getBSSAlarmHourlyFlowSummaryTemp', 'App\Http\Controllers\Api\Reports\TestReportControllerTemp@getBSSAlarmHourlyFlowSummaryTemp');


    Route::any('/getBSSNSSAlarmHourlyAPISummary', 'App\Http\Controllers\Api\Reports\NonHubSLAController@getBSSNSSAlarmHourlyAPISummary');
    


    Route::get('/export/Bss-Nss-report', 'App\Http\Controllers\Api\Reports\NonHubSLAController@exportBSSNSSAlarmHourlyAPISummary');
    Route::any('/event/timeline/{cat?}/{page?}/{limit?}/', 'App\Http\Controllers\Api\Reports\SLAController@eventTimeline');

    Route::any('/sla/report/{page?}/{limit?}', 'App\Http\Controllers\Api\Reports\SLAController@slaReportOld');
    Route::any('/sla-report/{page?}/{limit?}', 'App\Http\Controllers\Api\Reports\SLAController@slaReport');

    Route::any('/sla-report-dummy/{page?}/{limit?}', 'App\Http\Controllers\Api\Reports\SLAControllerDummy@slaReportDummy');


    Route::any('/sla-report-new/{page?}/{limit?}', 'App\Http\Controllers\Api\Reports\NonHubSLAController@NonHubSLAReport');

    Route::any('/sla/report-v2/{page?}/{limit?}', 'App\Http\Controllers\Api\Reports\SLAController@slaReportV2');
    //Route::any('/report/mutecall/{call_history_id?}', 'App\Http\Controllers\Api\Reports\SLAController@reportMutecall');
    Route::get('/export/slaReport', 'App\Http\Controllers\Api\Reports\SLAController@exportSlaReportOld');
    Route::get('/export/sla-report', 'App\Http\Controllers\Api\Reports\SLAController@exportSlaReport');
    Route::any('/report/mutecall/{call_history_id?}', function () {
        return "here";
    });



    Route::get('/export/sla-report-dummy', 'App\Http\Controllers\Api\Reports\SLAControllerDummy@exportSlaReportDummy');




    Route::get('/export/sla-report-new', 'App\Http\Controllers\Api\Reports\NonHubSLAController@exportNonHubSlaReport');

    Route::get('/call', 'App\Http\Controllers\Api\Team\TeamController@call');

    Route::post('/test-history', 'App\Http\Controllers\Api\TestCall\TestCallController@testCall');

    Route::any('/hpsm-live-tt-status', 'App\Http\Controllers\Api\OpenSDTT\HpsmSyncController@hpsmLiveTTStatus');

    Route::any('/hpsmtt-bulk-close', 'App\Http\Controllers\Api\OpenSDTT\HpsmSyncController@hpsmttBulkClose');


    Route::group(['middleware' => 'auth:api'], function () {
        Route::get('logout', 'api\Auth\AuthController@logout');
    });
});


Route::any('/read/json/p1p2', 'App\Http\Controllers\Api\OpenTT\P1P2OpenTTController@readJSONP1P2');
//test
Route::any('/read/json/readJSONP1P2Test', 'App\Http\Controllers\Api\OpenTT\P1P2OpenTTController@readJSONP1P2Test');


Route::any('/get/tt/details/{number}', 'App\Http\Controllers\Api\OpenTT\OpenTTController@getMtxTTDetailsByNumber');

Route::post('/post/mtx/hpsm/data', 'App\Http\Controllers\Api\OpenTT\OpenTTController@PostMTXHPSMData');


Route::any('/postman/dev', 'App\Http\Controllers\Api\OpenTT\DevTTController@PostMTXHPSMData');


Route::get('/read/json', 'App\Http\Controllers\Api\OpenTT\OpenTTController@readJSON');
Route::get('/read/updateBunchTTLast3Days', 'App\Http\Controllers\Api\OpenTT\OpenTTController@updateBunchTTLast3Days');
Route::get('/read1/json1', 'App\Http\Controllers\Api\OpenTT\OpenTTController@readJSON1');

Route::get('/delete/json/file', 'App\Http\Controllers\Api\OpenTT\OpenTTController@deleteJSONFile');

Route::get('/read/json/dev', 'App\Http\Controllers\Api\OpenTT\DevTTController@readJSON');


// ERROR BUCKET
Route::match(['get', 'post'], '/get-error-bucket/{cat?}/{page?}', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@errorBucket');


Route::get('/error-bucket-exportData/{cat?}', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@errorBucketExportData');

Route::match(['get', 'post'], '/get-error-bucket-list', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@getErrorBucketList');

Route::get('/export/closedTT/{cat?}', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@exportClosedTTData');

Route::get('/export/overallTT/{cat?}', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@exportOverallTTData');

Route::get('/export/smartCall/{cat?}', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@exportSmartCall');

Route::get('/export/cxxsmartCall/{cat?}', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@cxxexportSmartCall');

Route::get('/export/smartCallSpecificEvent/{cat?}', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@exportSmartCallSpecificEvent');


Route::get('/export/openedTT/{cat?}', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@exportOpenedTTData');


Route::get('/export/mttr-report/{cat?}', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@exportMttrReport');


Route::get('/export/e2eflowperformance', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@exportE2EFlowPerformance');


Route::get('/e2eReport/download', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@downloadE2EFlowByEmail');

Route::get('/e2eReport/download/sla', 'App\Http\Controllers\Api\Reports\ReportController@downloadSLAByEmail');

//Route::get('/e2e/24hour/report','App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@E2E24HourReport');

Route::get('/e2e/24hour/report', 'App\Http\Controllers\Api\Reports\ReportController@E2E24HourReport');
Route::get('/e2e/BSS-24hour/report', 'App\Http\Controllers\Api\Reports\ReportController@BSSE2E24HourReport');
Route::get('/e2e/NSS-24hour/report', 'App\Http\Controllers\Api\Reports\ReportController@NSSE2E24HourReport');
Route::get('/e2e/monthly/report', 'App\Http\Controllers\Api\Reports\ReportController@E2EMonthlyReport');

Route::get('/all-23-circle-automail-daily/report', 'App\Http\Controllers\Api\Reports\ReportController@getAll23CircleAutoMailDaily');
Route::get('/circle-automail-daily/report', 'App\Http\Controllers\Api\Reports\ReportController@getPANIndiaCircleAutoMailDaily');
Route::get('/pan-india-indus-automail-daily/report', 'App\Http\Controllers\Api\Reports\ReportController@getPANIndiaIndusCircleAutoMailDaily');
Route::get('/pan-india-atc-automail-daily/report', 'App\Http\Controllers\Api\Reports\ReportController@getPANIndiaAtcCircleAutoMailDaily');

Route::get('/convert-json-to-csv', 'App\Http\Controllers\Api\Reports\ReportController@convertJsonDataToCSV');

Route::get('/daily-auto-mail/report', 'App\Http\Controllers\Api\Reports\TestReportController@dailyAutoMail');

Route::get('/daily-nss-auto-mail/report', 'App\Http\Controllers\Api\Reports\TestReportController@dailyNssAutoMail');

Route::get('/daily-auto-mail/edgereport', 'App\Http\Controllers\Api\Reports\TestReportController@edgeReport');



Route::get('/daily-update-data/BSS', 'App\Http\Controllers\Api\Reports\TestReportController@getFileAndUpdateDB');
Route::get('/export-data/BSS', 'App\Http\Controllers\Api\Reports\TestReportController@exportFilteredCsv');


Route::get('/demo', 'App\Http\Controllers\Api\Reports\ReportController@demo');

Route::get('/sdttWise/slaReport', 'App\Http\Controllers\Api\Reports\DailyMailReportController@sdttWiseSlaReport');


Route::get('/hpsmAllTicketsAnalysis', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@hpsmAllTicketsAnalysis');


Route::post('/compare-tool', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@compareTool');

Route::get('/nodeEM-notFound-Report/{download?}', 'App\Http\Controllers\Api\Reports\E2EFlowPerformanceController@nodeNameEmNotDefinedTTAnalysis');
Route::get('/nodeEM-notFound-Report-download', 'App\Http\Controllers\Api\Reports\E2EFlowPerformanceController@nodeNameEmNotDefinedTTAnalysisDownload');



Route::post('/getChildAlarms', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@getChildAlarms');



Route::post('/getChildAlarmsDummy', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTControllerDummy@getChildAlarmsDummy');


Route::get('/live-update/{cat}/{status}', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@errorBuckeLiveUpdate');

Route::get('/test-route', 'App\Http\Controllers\Api\OpenTT\OpenTTController@testRoute');


Route::match(['get', 'post'], '/get-error-bucket-nss/{page?}', 'App\Http\Controllers\Api\OpenTT\OpenTTController@errorBucketNSSData');


Route::post('/trigger/request', 'App\Http\Controllers\Api\OpenTT\MTXTTController@TriggerData');


Route::match(['get', 'post'], '/callGetEndData', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@callGetEndData');


Route::any('/open-smartdesk-test-call', 'App\Http\Controllers\Api\OpenSDTT\OpenSDTTController@makeTestCall');


Route::any('/make-escalation-call', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@makeCall');

Route::any('/make-escalation-call-MTX', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@makeCallMTX');

Route::any('/make-escalation-call-v3-test', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@makeCallV3Test');

Route::get('/fetchLiveCall', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@fetchLiveCall');

Route::match(['get', 'post'], '/test-postman-hpsm', 'App\Http\Controllers\Api\OpenTT\OpenTTController@testHPSMTTCreation');


Route::match(['get', 'post'], '/test-send-mail', 'App\Http\Controllers\Api\OpenTT\NewOpenTTController@sendMailSSH');

Route::any('/cc-hpsm-sync', 'App\Http\Controllers\Api\OpenSDTT\HpsmSyncController@ccHpsmSync');


Route::match(['get', 'post'], '/send-whatsapp-msg', 'App\Http\Controllers\Api\WhatsApp\WhatsAppController@sendWhatsappMessage')->name('send.whatsapp.msg');

Route::get('/answered-unanswered-calls', 'App\Http\Controllers\Api\Reports\ReportController@downloadAnsweredUnansweredCalls')->name('answered.unanswered.calls');
Route::get('/answered-unanswered-calls2/{created_at?}/{rec_url2?}', 'App\Http\Controllers\Api\Reports\ReportController@downloadAnsweredUnansweredCalls');

Route::get('/answered-unanswered-calls/24hour/report', 'App\Http\Controllers\Api\Reports\ReportController@callReport24Hour');

// NodeNames where Alarms have NOT been generated in last 7 days
Route::get('/last-week-alarms-not-generated-report-download', 'App\Http\Controllers\Api\Reports\ReportController@alarmsNotGeneratedCSV');
Route::get('/last-week-alarms-not-generated-report-download-test/{startDate?}/{endDate?}', 'App\Http\Controllers\Api\Reports\ReportController@testalarmsNotGeneratedCSV');
Route::get('/last-week-alarms-not-generated-report', 'App\Http\Controllers\Api\Reports\ReportController@alarmsNotGeneratedMail');


// Opens/Active Alarms greater than 7 days
Route::get('/alarms-open-greater-than-7-days/{download?}', 'App\Http\Controllers\Api\Reports\ReportController@alarmsActiveMail');

Route::get('/make-kml-file', 'App\Http\Controllers\Api\TestController@makeKMLFile');

Route::get('/delete_unnecessary_files_logs', 'App\Http\Controllers\Api\OpenTT\SystemCleanController@deleteAllUnnecessaryFiles');

Route::get('/delete_files', 'App\Http\Controllers\Api\OpenTT\SystemCleanController@deleteFiles');

Route::get('/delete_files_1', 'App\Http\Controllers\Api\OpenTT\SystemCleanController@deleteFiles1');

Route::get('/read-core-cen-category', 'App\Http\Controllers\Api\OpenTT\SystemCleanController@readCoreCenCategory');

Route::get('/export/core-cen-category', 'App\Http\Controllers\Api\OpenTT\SystemCleanController@exportCoreCenCategory');

Route::match(['get', 'post'], '/server/uses/{optional?}', [SystemLoadController::class, 'serverUses']);

//Route::match(['get', 'post'], '/store-call-report',[SystemLoadController::class,'storeCallReport'])->name('store.call.report');
//Route::match(['get', 'post'], '/store-call-report',[OpenSDTTController::class,'store'])->name('store.call.report');

Route::match(['get', 'post'], '/store-call-report', [OpenSDTTController::class, 'saveFeedbackForm'])->name('store.call.report');
//Route::match(['get', 'post'], '/store-call-report',[CallFeedbackController::class,'saveFeedbackForm'])->name('store.call.report');


Route::match(['get', 'post'], '/call-history/filter/{table}', [OpenSDTTController::class, 'showFilterForm'])->name('call-history.filter');
Route::match(['get', 'post'], '/call-history/export/{table}', [OpenSDTTController::class, 'exportToCsv'])->name('call-history.export');
Route::match(['get', 'post'], '/get/query/to/result', [OpenSDTTController::class, 'getQueryToResult']);

//Route::match(['get', 'post'],'/send-top-10-nodes', [OpenSDTTController::class, 'sendTop10WorstNodesByDomain']);
// App\Http\Controllers\Api\Reports\ReportController

Route::match(['get', 'post'], '/send-top-10-nodes', [App\Http\Controllers\Api\Reports\ReportController::class, 'sendTop10WorstNodesByDomain']);

Route::match(['get', 'post'], '/test/mail', [SystemLoadController::class, 'sendTestMail']);

// ReportController 24 Hours
Route::get('/get-morethan-twenty-hours-reports', 'App\Http\Controllers\Api\Reports\ReportController@getMorethanTwentyFourHoursReport');

Route::post('/getBulkData', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@getCnocData');
Route::post('/get-person-names', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@getPersonNames');
Route::post('/bulk/esclation/update', 'App\Http\Controllers\Api\EmailMaster\EscalationMatrixController@bulkUpdateEsclation');

Route::post('/send-sms', 'App\Http\Controllers\SMSController@sendSMS');


// NSS sync route (10 minute window)
Route::any('/hpsm-sync-nss', 'App\Http\Controllers\Api\OpenSDTT\HpsmSyncController@ccHpsmSyncNSS');

// BSS sync route (20 minute window)
Route::any('/hpsm-sync-bss', 'App\Http\Controllers\Api\OpenSDTT\HpsmSyncController@ccHpsmSyncBSS');

//Daily TT Alarm Report
Route::get('/daily-tt-alarm', 'App\Http\Controllers\Api\Reports\DailyTTReportController@dailyTTAlarmReport');


Route::get('/daily-tt-alarm-dummy', 'App\Http\Controllers\Api\Reports\DailyTTReportControllerDummy@dailyTTAlarmReportDummy');
//nss alarm report
Route::get('/daily-nss-alarm', 'App\Http\Controllers\Api\Reports\DailyTTReportController@dailyTTNssAlarmReport');


Route::get('/daily-circle-bss-fire-and-smoke-alarm', 'App\Http\Controllers\Api\Reports\DailyTTReportController@dailyCircleBssFirenAndSmokeReport');

Route::get('/daily-tt-By-Call-Initiation', 'App\Http\Controllers\Api\Reports\DailyTTReportController@dailyTTCountByCallInitiationStatus');


Route::get('/bss-and-nss-report', 'App\Http\Controllers\Api\Reports\DailyTTReportController@exportBSSNSSAlarmHourlyAPISummaryReport');
Route::match(['get', 'post'], '/download-shift-raw-tt-report', 'App\Http\Controllers\Api\Reports\DailyTTReportController@downloadShiftRawTtReport');

Route::get('/nss-report', 'App\Http\Controllers\Api\Reports\DailyTTReportController@exportNSSAlarmHourlyAPISummaryReport');

Route::get('/open-tt-above-36hrs', 'App\Http\Controllers\Api\OpenTT\OpenUpdateClosedTTController@getOpenTTAbove36Hours');

//ankit
Route::any('/totalCallsInitiatedForTTCreated', 'App\Http\Controllers\Api\Reports\TestReportController@totalCallsInitiatedForTTCreated');
Route::any('/ttClosedWithDurationRange', 'App\Http\Controllers\Api\Reports\TestReportController@ttClosedWithDurationRange');
Route::any('/tt-duration-report', 'App\Http\Controllers\Api\Reports\TestReportController@numberOfCallsInitiatedForTTClosedWithDurationRange');
Route::any('/tts-For-Which-Calls-Initiated-TillLevel-4ForHubSites', 'App\Http\Controllers\Api\Reports\TestReportController@ttsForWhichCallsInitiatedTillLevel4ForHubSites');
Route::any('/tts-For-Which-CallsInitiated-TillLevel11-ForStrategicSites', 'App\Http\Controllers\Api\Reports\TestReportController@ttsForWhichCallsInitiatedTillLevel11ForStrategicSites');
Route::any('/tt-Count-By-CallInitiation-Status', 'App\Http\Controllers\Api\Reports\TestReportController@ttCountByCallInitiationStatus');

Route::any('/daily-sla-mail', 'App\Http\Controllers\Api\Reports\TestReportController@sendDailySlaMail');

Route::any('/circle-infra-lead', 'App\Http\Controllers\Api\Reports\TestReportController@circleInfraLead');
Route::any('/zone-circle-mapping', 'App\Http\Controllers\Api\Reports\TestReportController@zoneCircleMapping');

Route::any('/delete-bss-data', 'App\Http\Controllers\Api\Reports\DailyTTReportController@syncBSSNSSIDWithEscalationMatrix');


Route::any('/importFromUrl', 'App\Http\Controllers\Api\Reports\TestReportController@importFromUrl');

Route::any('/clearOldFiles', 'App\Http\Controllers\Api\Reports\TestReportController@clearOldFiles');

Route::any('/sla-controller', 'App\Http\Controllers\Api\Reports\SLAController@exportSlaReportDataMTX');


Route::any('/strategic-active-external-reading-pane-mail', 'App\Http\Controllers\Api\OpenSDTT\AllDomainsOpenSDTTController@sendStrategicActiveExternalReadingPaneMail');

Route::match(['get', 'post'], '/send-daily-tt-sla-summary-mail', [DailyTTReportController::class, 'sendDailyTtReportWithSummaryMail']);
Route::match(['get', 'post'], '/send-sla-escalated-d1-and-monthly-report-mail', [DailyTTReportController::class, 'sendSlaEscalatedD1AndMonthlyReportMail']);
Route::any('/getCXXSummary', [CXXSummaryController::class, 'getCXXSummary']);
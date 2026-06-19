<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Common\CommonController;
use App\Models\Alarm\P1P2_Alarm;
use App\Http\Helpers\CustomHelpers;
use App\Models\Alarm\P1P2ChildAlarms;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\Masters\DomainMaster;
use App\Models\Masters\UserDomainMaster;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Str;
use Http;

class P1P2DashboardComplianceController extends Controller
{

    public function __construct()
    {
        $this->commonController = new CommonController;
        ini_set("memory_limit", "-1");
    }

  
    /**
     * Step 1: RAN & PACO open P1/P2 counts (live from p1p2_alarms_tbl).
     */
    public function domainCounts(Request $request)
    {
        $alarmIds = P1P2ChildAlarms::pluck('ALARM_ID')->toArray();
        $domains = ['RAN', 'PACO','VOLTE','CLOUD','VAS','CSCORE'];

        $domainWisePriorityCount = $this->buildDomainPriorityCounts($alarmIds, $domains, null);

        return $this->commonController->response('success', 'Domain counts loaded.', [
            'domainWisePriorityCount' => $domainWisePriorityCount,
        ], 200);
    }

    private function buildDomainPriorityCounts(array $alarmIds, array $dashboardDomains, $action): array
    {
        $priorityCount = [];
        foreach ($dashboardDomains as $domainName) {
            $priorityCount[$domainName] = ['P1' => 0, 'P2' => 0, 'Total' => 0];
        }

        $query = P1P2_Alarm::query()
            ->select(
                'Domain',
                DB::raw("SUM(CASE WHEN (CASE WHEN degraded_priority IN ('P1','P2') THEN degraded_priority ELSE priority_by_p END) = 'P1' THEN 1 ELSE 0 END) AS P1_Count"),
                DB::raw("SUM(CASE WHEN (CASE WHEN degraded_priority IN ('P1','P2') THEN degraded_priority ELSE priority_by_p END) = 'P2' THEN 1 ELSE 0 END) AS P2_Count"),
                DB::raw("COUNT(*) AS Total_Count")
            )
            ->where('CURRENT_STATUS', 'OPEN')
            ->where('MTX_SERVICE_IMPACT','SA')
            ->where(function ($q) {
                $q->whereIn('priority_by_p', ['P1', 'P2'])
                    ->orWhereIn('degraded_priority', ['P1', 'P2']);
            })
            ->where(function ($q) {
                $q->where('priority_by_p', '!=', 'P2')
                    ->orWhereNull('degraded_priority')
                    ->orWhere('degraded_priority', '!=', 'P3');
            })
            ->where(function ($q) {
                $q->where('priority_by_p', '!=', 'P1')
                    ->orWhereNull('degraded_priority')
                    ->orWhere('degraded_priority', '!=', 'P3');
            })
            ->whereNotIn('id', $alarmIds)
            ->whereIn('Domain', $dashboardDomains);

        foreach ($query->groupBy('Domain')->orderByDesc('Total_Count')->get() as $item) {
            $priorityCount[$item->Domain] = [
                'P1' => (int) $item->P1_Count,
                'P2' => (int) $item->P2_Count,
                'Total' => (int) $item->Total_Count,
            ];
        }

        return $priorityCount;
    }

    /**
     * Last 7 days closed P1/P2 TT count (by CREATED_AT when status = CLOSE).
     */
    public function complianceDashboard(Request $request)
    {
        try {
            $endDate = $request->query('end_date')
                ? Carbon::parse($request->query('end_date'))->endOfDay()
                : Carbon::today()->endOfDay();

            $startDate = $request->query('start_date')
                ? Carbon::parse($request->query('start_date'))->startOfDay()
                : (clone $endDate)->subDays(6)->startOfDay();

            if ($startDate->gt($endDate)) {
                [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
            }

            $domains = ['RAN', 'PACO', 'VOLTE', 'CLOUD', 'VAS', 'CSCORE'];
            $alarmIds = P1P2ChildAlarms::pluck('ALARM_ID')->toArray();

            $periodDays = $startDate->diffInDays($endDate) + 1;
            $prevEnd = (clone $startDate)->subDay()->endOfDay();
            $prevStart = (clone $prevEnd)->subDays($periodDays - 1)->startOfDay();
           
            //this query for common 
            $dayWise = $this->buildDayWiseSummary($startDate, $endDate, $domains, $alarmIds);


            $totalP1P2TT = (int) array_sum(array_column($dayWise, 'p1p2_tt'));
            
            $prevTotal = $this->countClosedP1P2($prevStart, $prevEnd, $domains, $alarmIds);

            $currentMetrics = $this->aggregateCallMetrics($startDate, $endDate, $domains, $totalP1P2TT, $alarmIds);

            $previousMetrics = $this->aggregateCallMetrics($prevStart, $prevEnd, $domains, $prevTotal, $alarmIds);
            $incidentSla = $this->aggregateIncidentSlaMetrics($startDate, $endDate, $domains, $alarmIds);

            $incidentSlaCount = (int) $incidentSla['within_sla'];

            //$incidentSlaCount = (int)$incidentSla['within_sla'];

             $outofSla = $incidentSla['out_of_sla'];

              Log::info('outofSla', [
                'outofSla' => $outofSla,
               
            ]);

            $callsAttempted = (int) $currentMetrics['calls_attempted'];


            $callsAttended = (int) $currentMetrics['calls_attended'];

            
            $callsNotAttended = (int) $currentMetrics['calls_not_attended'];
            $totalExpectedCall = (int) $currentMetrics['total_expected_call'];
            $compliancePct = (int) $currentMetrics['compliance_pct'];
            $nonCompliancePct = (int) $currentMetrics['non_compliance_pct'];
            $cbPct = $this->calcRatioPct($callsAttempted, $totalExpectedCall);
            // Log::info('CB_DEBUG', [
            //     'callsAttempted' => $callsAttempted,
            //     'totalExpectedCall' => $totalExpectedCall,
            // ]);

            // Log::info('FINAL_KPI', [
            //     'totalP1P2TT' => $totalP1P2TT,
            //     'callsAttempted' => $callsAttempted,
            //     'totalExpectedCall' => $totalExpectedCall,
            //     'within_sla' => $incidentSla['within_sla'],
            //     'out_of_sla' => $incidentSla['out_of_sla'],
            // ]);
            
            $dcPct = $this->calcRatioPct($callsAttended, $callsAttempted);
            
            $eaPct = $this->calcRatioPct($incidentSlaCount, $totalP1P2TT);

            //$eaPct = $this->calcRatioPct(
            //    (int)$incidentSla['within_sla'],
            //    $totalP1P2TT
            //);

            $prevCallsAttempted = (int) $previousMetrics['calls_attempted'];
            $prevCallsAttended = (int) $previousMetrics['calls_attended'];
            $prevCallsNotAttended = (int) $previousMetrics['calls_not_attended'];

            // Log::info('KPI_DEBUG', [
            //     'totalP1P2TT'       => $totalP1P2TT,
            //     'callsAttempted'    => $callsAttempted,
            //     'callsAttended'     => $callsAttended,
            //     'totalExpectedCall' => $totalExpectedCall,
            
            //     'within_sla'        => $incidentSla['within_sla'],
            //     'out_of_sla'        => $incidentSla['out_of_sla'],
            //     'incidentSlaCount'  => $incidentSlaCount,
            
            //     'cbPct'             => $cbPct,
            //     'dcPct'             => $dcPct,
            //     'eaPct'             => $eaPct,
            // ]);

            $payload = [
                'dateRange' => [
                    'start' => $startDate->format('Y-m-d'),
                    'end' => $endDate->format('Y-m-d'),
                    'subtitle' => 'Closed P1P2 TT — ' . $startDate->format('d M') . ' to ' . $endDate->format('d M Y'),
                ],
                'kpi' => [
                    'total_p1p2_tt' => $totalP1P2TT,
                    'total_expected_call' => $totalExpectedCall,
                    'calls_attempted' => $callsAttempted,
                    'calls_attended' => $callsAttended,
                    'calls_not_attended' => $callsNotAttended,
                    'incident_sla_count' => $incidentSlaCount,
                    'compliance_pct' => $compliancePct,
                    'non_compliance_pct' => $nonCompliancePct,
                    'cb_pct' => $cbPct,
                    'dc_pct' => $dcPct,
                    'ea_pct' => $eaPct,
                    'trends' => [
                        'total_p1p2_tt' => $this->trendPercent($totalP1P2TT, $prevTotal),
                        'total_expected_call' => $this->trendPercent($totalExpectedCall, (int) $previousMetrics['total_expected_call']),
                        'calls_attempted' => $this->trendPercent($callsAttempted, $prevCallsAttempted),
                        'calls_attended' => $this->trendPercent($callsAttended, $prevCallsAttended),
                        'calls_not_attended' => $this->trendPercent($callsNotAttended, $prevCallsNotAttended),
                        'compliance_pct' => $this->trendPercent($compliancePct, (int) $previousMetrics['compliance_pct']),
                        'non_compliance_pct' => $this->trendPercent($nonCompliancePct, (int) $previousMetrics['non_compliance_pct']),
                    ],
                ],
                'charts' => [
                    'labels' => array_column($dayWise, 'shortLabel'),
                    'complianceTrend' => [
                        'compliance' => array_column($dayWise, 'compliance_pct'),
                        'nonCompliance' => array_column($dayWise, 'non_compliance_pct'),
                    ],
                    'callEfficiency' => [
                        'attempted' => array_column($dayWise, 'calls_attempted'),
                        'received' => array_column($dayWise, 'calls_attended'),
                        'notReceived' => array_column($dayWise, 'calls_not_attended'),
                    ],
                    'p1p2CallTrend' => [
                        'p1p2_tt' => array_column($dayWise, 'p1p2_tt'),
                        'callsAttempted' => array_column($dayWise, 'calls_attempted'),
                    ],
                    'callRatio' => [
                        'received' => $callsAttended,
                        'notReceived' => $callsNotAttended,
                    ],
                ],
                'dayWiseTable' => $dayWise,
                'dayWiseTotal' => [
                    'p1p2_tt' => $totalP1P2TT,
                    'calls_attempted' => $callsAttempted,
                    'calls_attended' => $callsAttended,
                    'calls_not_attended' => $callsNotAttended,
                    'compliance_pct' => $compliancePct,
                    'non_compliance_pct' => $nonCompliancePct,
                ],
            ];

            return $this->commonController->response('success', 'Compliance Dashboard loaded.', $payload, 200);
        } catch (\Throwable $e) {
            Log::error('complianceDashboard: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return $this->commonController->response('error', 'Failed to load compliance dashboard: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * P1/P2 TT where at least one call was connected with talk time > 0 seconds.
     */
     private function closedP1P2Query(Carbon $startDate, Carbon $endDate, array $domains, array $alarmIds)
{
    $attendedSql = $this->isCallAttendedSql('ch');

    return DB::table('p1p2_alarms_tbl as a')
        ->whereIn('a.CURRENT_STATUS', ['OPEN', 'CLOSE'])
        ->whereBetween('a.CREATED_AT', [$startDate, $endDate])
        ->whereIn('a.Domain', $domains)
        ->where('a.MTX_SERVICE_IMPACT', 'SA')
        ->where(function ($q) {
            $q->whereIn('a.priority_by_p', ['P1', 'P2'])
              ->orWhereIn('a.degraded_priority', ['P1', 'P2']);
        })
        ->whereNotIn('a.id', $alarmIds)
        ->whereExists(function ($query) use ($attendedSql) {
            $query->select(DB::raw(1))
                ->from('p1p2_call_history as ch')
                ->whereColumn('ch.SDTT_ID', 'a.MTX_UT_ID')
                ->where(function ($q) {
                    $q->where('ch.is_test_call', 0)
                      ->orWhereNull('ch.is_test_call');
                })
                // ✅ ADD THIS FILTER
                ->where(function ($q) {
                    $q->whereNull('ch.call_duration')
                      ->orWhere('ch.call_duration', '>', 0);
                })
                ->whereRaw($attendedSql);
        });
}

    private function countClosedP1P2(Carbon $startDate, Carbon $endDate, array $domains, array $alarmIds): int
    {
        return (int) $this->closedP1P2Query($startDate, $endDate, $domains, $alarmIds)->count();
    }

    private function callHistoryBaseQuery(Carbon $startDate, Carbon $endDate, array $domains)
    {
        return DB::table('p1p2_call_history')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->whereIn('Domain', $domains)
            ->where('service_impact', '!=', 'NSA')
            ->where(function ($q) {
                $q->where('is_test_call', 0)->orWhereNull('is_test_call');
            });
    }

    private function getTotalCallsReceived(Carbon $startDate, Carbon $endDate, array $domains, array $alarmIds): int
    {
        $utIds = $this->closedP1P2UtIds($startDate, $endDate, $domains, $alarmIds);

        if (empty($utIds)) {
            return 0;
        }

        return (int) DB::table('p1p2_call_history as ch')
            ->whereIn('ch.SDTT_ID', $utIds)
            ->where('ch.call_duration', '>', 0)
            ->whereIn('ch.Domain', $domains)
            ->whereBetween('ch.created_at', [$startDate, $endDate])
            ->where(function ($q) {
                $q->where('ch.is_test_call', 0)->orWhereNull('ch.is_test_call');
            })
            ->distinct('ch.call_history_id')
            ->count('ch.call_history_id');
    }

    /**
     * UT IDs for closed P1/P2 TTs in the selected period (same scope as calls report export).
     */
    private function closedP1P2UtIds(Carbon $startDate, Carbon $endDate, array $domains, array $alarmIds): array
    {
        return $this->closedP1P2Query($startDate, $endDate, $domains, $alarmIds)
            ->pluck('a.MTX_UT_ID')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Sum of call attempts per closed P1/P2 TT — matches calls_report "Call Attempts" column total.
     */
    private function countCallsAttemptedForClosedP1P2(Carbon $startDate, Carbon $endDate, array $domains, array $alarmIds): int
    {
        $utIds = $this->closedP1P2UtIds($startDate, $endDate, $domains, $alarmIds);

        if (empty($utIds)) {
            return 0;
        }

        return (int) DB::table('p1p2_call_history as ch')
            ->whereIn('ch.SDTT_ID', $utIds)
            ->whereBetween('ch.created_at', [$startDate, $endDate])
            ->whereIn('ch.Domain', $domains)
            ->where(function ($q) {
                $q->where('ch.is_test_call', 0)->orWhereNull('ch.is_test_call');
            })
            ->count();
    }
    

    /**
     * Attended = event Connected (or contains "connect") with talk time > 0 seconds.
     */
    private function isCallAttendedSql(string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
    
        return "(
            LOWER(TRIM(COALESCE({$prefix}event, ''))) LIKE '%connect%'
            AND (
                {$prefix}call_duration > 0
                OR {$prefix}call_duration IS NULL
            )
        )";
    }


   

    

    private function aggregateCallMetrics(Carbon $startDate, Carbon $endDate, array $domains, int $closedP1P2TT, array $alarmIds): array
    {
        $callsAttempted = $this->countCallsAttemptedForClosedP1P2($startDate, $endDate, $domains, $alarmIds);
        $callsAttended = $this->getTotalCallsReceived($startDate, $endDate, $domains, $alarmIds);


        $callsNotAttended = max($callsAttempted - $callsAttended, 0);

        $totalExpectedCall = $this->calculateTotalExpectedCall(
            $startDate,
            $endDate,
            $domains,
            $alarmIds
        );



        $complianceBase = $totalExpectedCall > 0 ? $totalExpectedCall : $callsAttempted;


        $compliancePct = $complianceBase > 0
            ? min(100, (int) round(($callsAttended / $complianceBase) * 100))
            : 0;
        $nonCompliancePct = min(100, max(100 - $compliancePct, $complianceBase > 0
            ? (int) round(($callsNotAttended / $complianceBase) * 100)
            : 0));

            // Log::info('ATTEMPT_DEBUG',[
            //     'callsAttempted' => $callsAttempted,
            //     'p1L1Count' => $p1L1Count,
            //     'p2L1Count' => $p2L1Count,
            //     'totalExpectedCall' => $totalExpectedCall,
            // ]);


            // Log::info('EXPECTED_CALL_DEBUG', [
            //     'p1L1Count' => $p1L1Count,
            //     'p2L1Count' => $p2L1Count,
            //     'p1Expected' => $p1Expected,
            //     'p2Expected' => $p2Expected,
            //     'totalExpectedCall' => $totalExpectedCall,
            // ]);

            // Log::info('KPI_EXPECTED_DEBUG', [
            //     'p1L1Count' => $p1L1Count,
            //     'p2L1Count' => $p2L1Count,
            //     'totalExpectedCall' => $totalExpectedCall,
            //     'callsAttempted' => $callsAttempted,
            // ]);

        return [
            'calls_attempted' => $callsAttempted,

            'calls_attended' => $callsAttended,
            'calls_not_attended' => $callsNotAttended,
            'total_expected_call' => $totalExpectedCall,
            'compliance_pct' => $compliancePct,
            'non_compliance_pct' => $nonCompliancePct,
        ];
    }

    /**
     * Compliance % vs Non-Compliance % Trend (line chart).
     */
    public function complianceNonComplianceTrend(Request $request)
    {
        try {
            $ctx = $this->getComplianceContext($request);

            return $this->commonController->response('success', 'Compliance trend loaded.', [
                'labels' => array_column($ctx['dayWise'], 'shortLabel'),
                'cb' => array_column($ctx['dayWise'], 'cb_pct'),
                'dc' => array_column($ctx['dayWise'], 'dc_pct'),
                'ea' => array_column($ctx['dayWise'], 'ea_pct'),
            ], 200);
        } catch (\Throwable $e) {
            return $this->complianceWidgetError('complianceNonComplianceTrend', $e);
        }
    }

    /**
     * Call Handling Efficiency — Attempted / Received / Not Received (day-wise bar chart).
     */
    public function callHandlingEfficiencyDaywise(Request $request)
    {
        try {
            $ctx = $this->getComplianceContext($request);

            return $this->commonController->response('success', 'Call handling efficiency loaded.', [
                'labels' => array_column($ctx['dayWise'], 'shortLabel'),
                'attempted' => array_column($ctx['dayWise'], 'calls_attempted'),
                'received' => array_column($ctx['dayWise'], 'calls_attended'),
                'notReceived' => array_column($ctx['dayWise'], 'calls_not_attended'),
            ], 200);
        } catch (\Throwable $e) {
            return $this->complianceWidgetError('callHandlingEfficiencyDaywise', $e);
        }
    }

    /**
     * SLA Performance — incident TT within vs out of SLA (first attended call within 20 mins).
     */
    public function slaPerformanceWithinOut(Request $request)
    {
        try {
            $ctx = $this->getComplianceContext($request);

            return $this->commonController->response('success', 'SLA performance loaded.', [
                'labels' => array_column($ctx['dayWise'], 'shortLabel'),
                'withinSla' => array_column($ctx['dayWise'], 'within_sla'),
                'outOfSla' => array_column($ctx['dayWise'], 'out_of_sla'),
            ], 200);
        } catch (\Throwable $e) {
            return $this->complianceWidgetError('slaPerformanceWithinOut', $e);
        }
    }

    /**
     * Call Conversion Ratio (donut — TT-wise attended % buckets).
     */
    public function callConversionRatio(Request $request)
    {
        try {
            $ctx = $this->getComplianceContext($request);
            $result = $this->buildAttendantPctBuckets(
                $ctx['startDate'],
                $ctx['endDate'],
                $ctx['domains'],
                $ctx['alarmIds']
            );

            return $this->commonController->response('success', 'Call conversion ratio loaded.', $result, 200);
        } catch (\Throwable $e) {
            return $this->complianceWidgetError('callConversionRatio', $e);
        }
    }

    /**
     * Call Attendant Insight donut — SNOC / COG / CIRCLE (person_level filter).
     */
    public function callAttendantInsight(Request $request)
    {
        try {
            $type = strtolower(trim((string) $request->query('type', 'snoc')));

            if (!in_array($type, ['snoc', 'cog', 'circle'], true)) {
                return $this->commonController->response('error', 'Invalid attendant insight type.', [], 422);
            }

            $ctx = $this->getComplianceContext($request);
            $result = $this->buildAttendantPctBuckets(
                $ctx['startDate'],
                $ctx['endDate'],
                $ctx['domains'],
                $ctx['alarmIds'],
                $type
            );

            return $this->commonController->response('success', 'Call attendant insight loaded.', $result, 200);
        } catch (\Throwable $e) {
            return $this->complianceWidgetError('callAttendantInsight', $e);
        }
    }

    /**
     * Circle-wise call attendant % bar chart.
     */
    public function circleWiseCallAttendant(Request $request)
    {
        try {
            $ctx = $this->getComplianceContext($request);
            $circleStats = $this->buildCircleWiseAttendantStats(
                $ctx['startDate'],
                $ctx['endDate'],
                $ctx['domains'],
                $ctx['alarmIds']
            );

            $labels = [];
            $values = [];

            foreach ($circleStats as $circle => $stats) {
                $labels[] = $circle;
                $values[] = (int) $stats['pct'];
            }

            return $this->commonController->response('success', 'Circle-wise call attendant loaded.', [
                'labels' => $labels,
                'values' => $values,
            ], 200);
        } catch (\Throwable $e) {
            return $this->complianceWidgetError('circleWiseCallAttendant', $e);
        }
    }

    /**
     * P1P2 TT vs Calls Attempted Trend (combo bar + line chart).
     */
    public function p1p2TtVsCallsAttemptedTrend(Request $request)
    {
        try {
            $ctx = $this->getComplianceContext($request);

            return $this->commonController->response('success', 'P1P2 TT vs calls attempted trend loaded.', [
                'labels' => array_column($ctx['dayWise'], 'shortLabel'),
                'p1p2_tt' => array_column($ctx['dayWise'], 'p1p2_tt'),
                'callsAttempted' => array_column($ctx['dayWise'], 'calls_attempted'),
            ], 200);
        } catch (\Throwable $e) {
            return $this->complianceWidgetError('p1p2TtVsCallsAttemptedTrend', $e);
        }
    }

    /**
     * Day-wise Performance Summary (table rows + total).
     */
    public function dayWisePerformanceSummary(Request $request)
    {
        try {
            $ctx = $this->getComplianceContext($request);
            $dayWise = $ctx['dayWise'];

            $totalP1P2TT = (int) array_sum(array_column($dayWise, 'p1p2_tt'));
            $metrics = $this->aggregateCallMetrics(
                $ctx['startDate'],
                $ctx['endDate'],
                $ctx['domains'],
                $totalP1P2TT,
                $ctx['alarmIds']
            );

            return $this->commonController->response('success', 'Day-wise performance summary loaded.', [
                'rows' => $dayWise,
                'total' => [
                    'date' => 'Total',
                    'p1p2_tt' => $totalP1P2TT,
                    'calls_attempted' => (int) $metrics['calls_attempted'],
                    'calls_attended' => (int) $metrics['calls_attended'],
                    'within_sla' => (int) array_sum(array_column($dayWise, 'within_sla')),
                    'out_of_sla' => (int) array_sum(array_column($dayWise, 'out_of_sla')),
                    'compliance_pct' => (int) $metrics['compliance_pct'],
                    'non_compliance_pct' => (int) $metrics['non_compliance_pct'],
                ],
            ], 200);
        } catch (\Throwable $e) {
            return $this->complianceWidgetError('dayWisePerformanceSummary', $e);
        }
    }

    // private function getComplianceContext(Request $request): array
    // {
    //     $endDate = $request->query('end_date')
    //         ? Carbon::parse($request->query('end_date'))->endOfDay()
    //         : Carbon::today()->endOfDay();

    //     $startDate = $request->query('start_date')
    //         ? Carbon::parse($request->query('start_date'))->startOfDay()
    //         : (clone $endDate)->subDays(6)->startOfDay();

    //     if ($startDate->gt($endDate)) {
    //         [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
    //     }

    //     $domains = ['RAN', 'PACO', 'VOLTE', 'CLOUD', 'VAS', 'CSCORE'];
    //     $alarmIds = P1P2ChildAlarms::pluck('ALARM_ID')->toArray();
    //     $dayWise = $this->buildDayWiseSummary($startDate, $endDate, $domains, $alarmIds);

    //     return compact('startDate', 'endDate', 'domains', 'alarmIds', 'dayWise');
    // }

    private function getComplianceContext(Request $request): array
    {
        $endDate = $request->query('end_date')
            ? Carbon::parse($request->query('end_date'))->endOfDay()
            : Carbon::today()->endOfDay();

        $startDate = $request->query('start_date')
            ? Carbon::parse($request->query('start_date'))->startOfDay()
            : (clone $endDate)->subDays(6)->startOfDay();

        if ($startDate->gt($endDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        $domains = ['RAN', 'PACO', 'VOLTE', 'CLOUD', 'VAS', 'CSCORE'];
        $alarmIds = P1P2ChildAlarms::pluck('ALARM_ID')->toArray();
        $dayWise = $this->buildDayWiseSummary($startDate, $endDate, $domains, $alarmIds);

        return compact('startDate', 'endDate', 'domains', 'alarmIds', 'dayWise');
    }

    private function complianceWidgetError(string $method, \Throwable $e)
    {
        Log::error($method . ': ' . $e->getMessage(), [
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        return $this->commonController->response(
            'error',
            'Failed to load compliance widget: ' . $e->getMessage(),
            [],
            500
        );
    }

    /**
     * Incident TT SLA: within = first attended call within 20 mins of alarm creation.
     */
    private function aggregateIncidentSlaMetrics(
        Carbon $startDate,
        Carbon $endDate,
        array $domains,
        array $alarmIds
    ): array {
        $attendedSql = $this->isCallAttendedSql('ch');
    
        $firstCallSub = DB::table('p1p2_call_history as ch')
            ->select(
                'ch.SDTT_ID',
                DB::raw('MIN(ch.created_at) as first_call_at')
            )
            ->where(function ($q) {
                $q->where('ch.is_test_call', 0)
                  ->orWhereNull('ch.is_test_call');
            })
            ->whereRaw($attendedSql)
            ->groupBy('ch.SDTT_ID');
    
        $row = DB::table('p1p2_alarms_tbl as a')
            ->joinSub($firstCallSub, 'fc', function ($join) {
                $join->on('a.MTX_UT_ID', '=', 'fc.SDTT_ID');
            })
            ->whereIn('a.CURRENT_STATUS', ['OPEN', 'CLOSE'])
            ->whereBetween('a.CREATED_AT', [$startDate, $endDate])
            ->whereIn('a.Domain', $domains)
            ->where('a.MTX_SERVICE_IMPACT', 'SA')
            ->where(function ($q) {
                $q->whereIn('a.priority_by_p', ['P1', 'P2'])
                  ->orWhereIn('a.degraded_priority', ['P1', 'P2']);
            })
            ->whereNotIn('a.id', $alarmIds)
            ->selectRaw('COUNT(DISTINCT a.id) as total')
            ->selectRaw("
                COUNT(
                    DISTINCT CASE
                        WHEN TIMESTAMPDIFF(
                            MINUTE,
                            a.CREATED_AT,
                            fc.first_call_at
                        ) <= 20
                        THEN a.id
                    END
                ) as within_sla
            ")
            ->selectRaw("
                COUNT(
                    DISTINCT CASE
                        WHEN TIMESTAMPDIFF(
                            MINUTE,
                            a.CREATED_AT,
                            fc.first_call_at
                        ) > 20
                        THEN a.id
                    END
                ) as out_of_sla
            ")
            ->first();
    
        Log::info('SLA_DEBUG', [
            'total'      => (int) ($row->total ?? 0),
            'within_sla' => (int) ($row->within_sla ?? 0),
            'out_of_sla' => (int) ($row->out_of_sla ?? 0),
        ]);
    
        return [
            'within_sla' => (int) ($row->within_sla ?? 0),
            'out_of_sla' => (int) ($row->out_of_sla ?? 0),
        ];
    }

    private function buildDayWiseSummary(Carbon $startDate, Carbon $endDate, array $domains, array $alarmIds): array
    {
        $ttCounts = $this->closedP1P2Query($startDate, $endDate, $domains, $alarmIds)
            ->selectRaw('DATE(a.CREATED_AT) as day_key, COUNT(*) as cnt')
            ->groupBy(DB::raw('DATE(a.CREATED_AT)'))
            ->pluck('cnt', 'day_key');

        $rows = [];

        $cursor = $startDate->copy()->startOfDay();

        while ($cursor->lte($endDate)) {
            $dayStart = $cursor->copy()->startOfDay();
            $dayEnd = $cursor->copy()->endOfDay();
            $key = $cursor->format('Y-m-d');
            $p1p2TT = (int) ($ttCounts[$key] ?? 0);
            $metrics = $this->aggregateCallMetrics($dayStart, $dayEnd, $domains, $p1p2TT, $alarmIds);
            $sla = $this->aggregateIncidentSlaMetrics($dayStart, $dayEnd, $domains, $alarmIds);
            $withinSla = (int) $sla['within_sla'];
            $totalExpectedDay = $this->calculateTotalExpectedCall(
                $dayStart,
                $dayEnd,
                $domains,
                $alarmIds
            );

            $callsAttemptedDay = (int) $metrics['calls_attempted'];
                        $callsAttendedDay = (int) $metrics['calls_attended'];
                        $compliancePct = $p1p2TT > 0
                            ? min(100, (int) round(($withinSla / $p1p2TT) * 100))
                            : 0;

                // Log::info('DAY_EXPECTED_DEBUG', [
                //     'date' => $key,
                //     'p1L1Count' => $p1L1Count,
                //     'p2L1Count' => $p2L1Count,
                //     'totalExpectedDay' => $totalExpectedDay,
                // ]);


                // Log::info('TREND_CHECK',[
                //     'date' => $key,
                //     'callsAttemptedDay' => $callsAttemptedDay,
                //     'totalExpectedDay' => $totalExpectedDay,
                //     'cb_pct' => $this->calcRatioPct($callsAttemptedDay, $totalExpectedDay),
                // ]);


                // Log::info('DAY_EXPECTED_DEBUG', [
                //     'date' => $key,
                //     'p1L1Count' => $p1L1Count,
                //     'p2L1Count' => $p2L1Count,
                //     'totalExpectedDay' => $totalExpectedDay,
                //     'callsAttemptedDay' => $callsAttemptedDay,
                // ]);


                // Log::info([
                //     'date' => $key,
                //     'p1p2TT' => $p1p2TT,
                //     'withinSla' => $withinSla,
                //     'callsAttempted' => $callsAttemptedDay,
                //     'callsAttended' => $callsAttendedDay,
                //     'totalExpectedDay' => $totalExpectedDay,
                //     'cb_pct' => $this->calcRatioPct($callsAttemptedDay,$totalExpectedDay),
                //     'dc_pct' => $this->calcRatioPct($callsAttendedDay,$callsAttemptedDay),
                //     'ea_pct' => $this->calcRatioPct($withinSla,$p1p2TT),
                // ]);


                // Log::info('TREND_DAY', [
                //     'date' => $key,
                //     'callsAttempted' => $callsAttemptedDay,
                //     'totalExpectedDay' => $totalExpectedDay,
                //     'cb_pct' => $this->calcRatioPct($callsAttemptedDay, $totalExpectedDay),
                // ]);





            $rows[] = [
                'date' => $cursor->format('d M Y'),
                'label' => $cursor->format('d M Y'),
                'shortLabel' => $cursor->format('d M'),
                'p1p2_tt' => $p1p2TT,
                'calls_attempted' => $callsAttemptedDay,
                'calls_attended' => $callsAttendedDay,
                'calls_not_attended' => (int) $metrics['calls_not_attended'],
                'within_sla' => $withinSla,
                'out_of_sla' => (int) $sla['out_of_sla'],
                'total_expected_call' => $totalExpectedDay,
                'cb_pct' => $this->calcRatioPct($callsAttemptedDay, $totalExpectedDay),
                'dc_pct' => $this->calcRatioPct($callsAttendedDay, $callsAttemptedDay),
                'ea_pct' => $this->calcRatioPct($withinSla, $p1p2TT),
                'compliance_pct' => $compliancePct,
                'non_compliance_pct' => min(100, max(0, 100 - $compliancePct)),
            ];

            $cursor->addDay();
        }

        return $rows;
    }

    private function trendPercent($current, $previous): array
    {
        $current = (float) $current;
        $previous = (float) $previous;

        if ($previous <= 0) {
            $change = $current > 0 ? 100 : 0;
        } else {
            $change = round((($current - $previous) / $previous) * 100);
        }

        return [
            'value' => abs($change),
            'direction' => $change >= 0 ? 'up' : 'down',
        ];
    }

    private function calcRatioPct($numerator, $denominator): int
    {
        $numerator = (float) $numerator;
        $denominator = (float) $denominator;

        if ($denominator <= 0) {
            return 0;
        }

        return (int) round(($numerator / $denominator) * 100);
    }

    /**
     * person_level mapping for Call Attendant Insight donuts.
     */
    private function attendantInsightLevels(string $insightType): array
    {
        $map = [
            'circle' => ['L1', 'L2', 'L3', 'L4', 'L11'],
            'snoc' => ['L5', 'L6', 'L7', 'L8', 'L9', 'L10'],
            'cog' => ['L12', 'L13', 'L14'],
        ];

        return $map[strtolower($insightType)] ?? [];
    }

    /**
     * Bucket TT rows by attended % vs expected calls (>90, 80-90, 70-80, <70).
     */
    private function buildAttendantPctBuckets(
        Carbon $startDate,
        Carbon $endDate,
        array $domains,
        array $alarmIds,
        ?string $insightType = null
    ): array {
        $insightLevels = $insightType !== null
            ? array_map('strtoupper', $this->attendantInsightLevels($insightType))
            : null;

        $alarms = $this->closedP1P2Query($startDate, $endDate, $domains, $alarmIds)
            ->select(
                'a.MTX_UT_ID',
                'a.MTX_HPSM_TT',
                'a.Domain',
                'a.MTX_SPAN_CIR_NAME',
                'a.priority_by_p',
                'a.degraded_priority',
                'a.Impact_Sms'
            )
            ->get();

        $callHistoryGrouped = $this->loadCallHistoryGroupedByUtId($startDate, $endDate, $domains);

        $buckets = [
            'gt90' => 0,
            '80_90' => 0,
            '70_80' => 0,
            'lt70' => 0,
        ];

        foreach ($alarms as $alarm) {
            $callHistories = $callHistoryGrouped->get($alarm->MTX_UT_ID, collect());
            $levelCounts = $this->buildExpectedLevelCountsForAlarm($alarm, $callHistories);
            $expected = $this->sumExpectedForInsightLevels($levelCounts, $insightLevels);

            if ($expected <= 0) {
                continue;
            }

            $attended = $this->countAttendedAtInsightLevels($callHistories, $insightLevels);
            $pct = min(100, ($attended / $expected) * 100);
            $bucket = $this->attendedPctBucket($pct);
            $buckets[$bucket]++;
        }

        return [
            'labels' => ['>90%', '80-90%', '70-80%', '<70%'],
            'values' => [
                $buckets['gt90'],
                $buckets['80_90'],
                $buckets['70_80'],
                $buckets['lt70'],
            ],
            'total' => array_sum($buckets),
        ];
    }

    private function attendedPctBucket(float $pct): string
    {
        if ($pct > 90) {
            return 'gt90';
        }
        if ($pct >= 80) {
            return '80_90';
        }
        if ($pct >= 70) {
            return '70_80';
        }

        return 'lt70';
    }

    private function attendedPctBucketLabel(float $pct): string
    {
        $map = [
            'gt90' => '>90%',
            '80_90' => '80-90%',
            '70_80' => '70-80%',
            'lt70' => '<70%',
        ];

        return $map[$this->attendedPctBucket($pct)] ?? '<70%';
    }

    private function exportAttendantPctRows(
        Carbon $startDate,
        Carbon $endDate,
        array $domains,
        array $alarmIds,
        ?string $insightType = null
    ): array {
        $insightLevels = $insightType !== null
            ? array_map('strtoupper', $this->attendantInsightLevels($insightType))
            : null;

        $alarms = $this->closedP1P2Query($startDate, $endDate, $domains, $alarmIds)
            ->select(
                'a.MTX_UT_ID',
                'a.MTX_HPSM_TT',
                'a.Domain',
                'a.MTX_SPAN_CIR_NAME',
                'a.priority_by_p',
                'a.degraded_priority',
                'a.Impact_Sms'
            )
            ->orderByDesc('a.CREATED_AT')
            ->get();

        $callHistoryGrouped = $this->loadCallHistoryGroupedByUtId($startDate, $endDate, $domains);
        $rows = [];

        foreach ($alarms as $alarm) {
            $callHistories = $callHistoryGrouped->get($alarm->MTX_UT_ID, collect());
            $levelCounts = $this->buildExpectedLevelCountsForAlarm($alarm, $callHistories);
            $expected = $this->sumExpectedForInsightLevels($levelCounts, $insightLevels);

            if ($expected <= 0) {
                continue;
            }

            $attended = $this->countAttendedAtInsightLevels($callHistories, $insightLevels);
            $pct = min(100, round(($attended / $expected) * 100, 2));

            $rows[] = [
                $alarm->MTX_HPSM_TT,
                $alarm->MTX_UT_ID,
                $alarm->Domain,
                strtoupper(trim((string) ($alarm->MTX_SPAN_CIR_NAME ?? ''))),
                $expected,
                $attended,
                $pct . '%',
                $this->attendedPctBucketLabel((float) $pct),
            ];
        }

        return $rows;
    }

    private function exportCircleWiseAttendantRows(
        Carbon $startDate,
        Carbon $endDate,
        array $domains,
        array $alarmIds
    ): array {
        $circleStats = $this->buildCircleWiseAttendantStats($startDate, $endDate, $domains, $alarmIds);
        $rows = [];

        foreach ($circleStats as $circle => $stats) {
            $rows[] = [
                $circle,
                (int) $stats['expected'],
                (int) $stats['attended'],
                $stats['pct'] . '%',
                $this->attendedPctBucketLabel((float) $stats['pct']),
            ];
        }

        return $rows;
    }

    private function buildCircleWiseAttendantStats(
        Carbon $startDate,
        Carbon $endDate,
        array $domains,
        array $alarmIds
    ): array {
        $alarms = $this->closedP1P2Query($startDate, $endDate, $domains, $alarmIds)
            ->select(
                'a.MTX_UT_ID',
                'a.MTX_SPAN_CIR_NAME',
                'a.priority_by_p',
                'a.degraded_priority',
                'a.Impact_Sms'
            )
            ->get();

        $callHistoryGrouped = $this->loadCallHistoryGroupedByUtId($startDate, $endDate, $domains);
        $circleStats = [];

        foreach ($alarms as $alarm) {
            $circle = strtoupper(trim((string) ($alarm->MTX_SPAN_CIR_NAME ?? '')));
            if ($circle === '') {
                continue;
            }

            $callHistories = $callHistoryGrouped->get($alarm->MTX_UT_ID, collect());
            $expected = $this->calculateExpectedCallsForAlarm($alarm, $callHistories);
            $attended = $this->countAttendedAtInsightLevels($callHistories, null);

            if (!isset($circleStats[$circle])) {
                $circleStats[$circle] = ['expected' => 0, 'attended' => 0, 'pct' => 0];
            }

            $circleStats[$circle]['expected'] += $expected;
            $circleStats[$circle]['attended'] += $attended;
        }

        foreach ($circleStats as $circle => $stats) {
            $expected = (int) $stats['expected'];
            $attended = (int) $stats['attended'];
            $circleStats[$circle]['pct'] = $expected > 0
                ? (int) round(min(100, ($attended / $expected) * 100))
                : 0;
        }

        uksort($circleStats, 'strcasecmp');

        return $circleStats;
    }

    private function sumExpectedForInsightLevels(array $levelCounts, ?array $insightLevels): int
    {
        if ($insightLevels === null) {
            return array_sum($levelCounts);
        }

        $sum = 0;
        foreach ($insightLevels as $level) {
            $sum += (int) ($levelCounts[strtoupper($level)] ?? 0);
        }

        return $sum;
    }

    private function countAttendedAtInsightLevels($callHistories, ?array $insightLevels): int
    {
        return $callHistories->filter(function ($call) use ($insightLevels) {
            if (!$this->isCallAttendedRecord($call)) {
                return false;
            }

            if ($insightLevels === null) {
                return true;
            }

            $level = strtoupper(trim((string) ($call->person_level ?? '')));

            return in_array($level, $insightLevels, true);
        })->count();
    }

    private function isCallAttendedRecord($call): bool
    {
        $event = strtolower(trim((string) ($call->event ?? '')));

        if (!str_contains($event, 'connect')) {
            return false;
        }

        return $this->callDurationSeconds($call->call_duration ?? 0) > 0;
    }

    private function callDurationSeconds($duration): int
    {
        if ($duration === null || $duration === '') {
            return 0;
        }

        if (is_numeric($duration)) {
            return max(0, (int) $duration);
        }

        if (preg_match('/^(\d{1,2}):(\d{2}):(\d{2})$/', trim((string) $duration), $matches)) {
            return ((int) $matches[1] * 3600) + ((int) $matches[2] * 60) + (int) $matches[3];
        }

        return max(0, (int) preg_replace('/\D/', '', (string) $duration));
    }

    private function exportIncidentSlaRows(Carbon $startDate, Carbon $endDate, array $domains, array $alarmIds): array
    {
        $attendedSql = $this->isCallAttendedSql('ch');
        $firstCallSub = DB::table('p1p2_call_history as ch')
            ->select('ch.SDTT_ID', DB::raw('MIN(ch.created_at) as first_call_at'))
            ->where(function ($q) {
                $q->where('ch.is_test_call', 0)->orWhereNull('ch.is_test_call');
            })
            ->whereRaw($attendedSql)
            ->groupBy('ch.SDTT_ID');

        return DB::table('p1p2_alarms_tbl as a')
            ->leftJoinSub($firstCallSub, 'fc', 'a.MTX_UT_ID', '=', 'fc.SDTT_ID')
            ->whereIn('a.CURRENT_STATUS', ['OPEN', 'CLOSE'])
            ->whereBetween('a.CREATED_AT', [$startDate, $endDate])
            ->whereIn('a.Domain', $domains)
            ->where('a.MTX_SERVICE_IMPACT', 'SA')
            ->where(function ($q) {
                $q->whereIn('a.priority_by_p', ['P1', 'P2'])
                    ->orWhereIn('a.degraded_priority', ['P1', 'P2']);
            })
            ->whereNotIn('a.id', $alarmIds)
            ->select(
                'a.MTX_HPSM_TT',
                'a.MTX_UT_ID',
                'a.Domain',
                'a.MTX_SPAN_CIR_NAME',
                'a.CREATED_AT',
                'fc.first_call_at'
            )
            ->selectRaw('TIMESTAMPDIFF(MINUTE, a.CREATED_AT, fc.first_call_at) as minutes_to_first_call')
            ->selectRaw("CASE WHEN fc.first_call_at IS NOT NULL AND TIMESTAMPDIFF(MINUTE, a.CREATED_AT, fc.first_call_at) <= 20 THEN 'Within SLA' ELSE 'Out of SLA' END as sla_status")
            ->orderByDesc('a.CREATED_AT')
            ->get()
            ->map(function ($row) {
                return [
                    $row->MTX_HPSM_TT,
                    $row->MTX_UT_ID,
                    $row->Domain,
                    $row->MTX_SPAN_CIR_NAME,
                    $row->CREATED_AT,
                    $row->first_call_at,
                    $row->minutes_to_first_call,
                    $row->sla_status,
                ];
            })
            ->toArray();
    }

   

    /**
     * CSV export for compliance dashboard cards (download icon).
     */
    public function exportComplianceCsv(Request $request)
    {
        try {
            $exportType = strtolower(trim((string) $request->query('export_type', '')));
            $ctx = $this->getComplianceContext($request);
            $startDate = $ctx['startDate'];
            $endDate = $ctx['endDate'];
            $domains = $ctx['domains'];
            $alarmIds = $ctx['alarmIds'];
            $dayWise = $ctx['dayWise'];

            $totalP1P2TT = (int) array_sum(array_column($dayWise, 'p1p2_tt'));
            $metrics = $this->aggregateCallMetrics($startDate, $endDate, $domains, $totalP1P2TT, $alarmIds);
            $incidentSla = $this->aggregateIncidentSlaMetrics($startDate, $endDate, $domains, $alarmIds);
            $incidentSlaCount = (int) $incidentSla['within_sla'];

            $rows = [];
            $headers = [];
            $filename = 'compliance-export-' . $exportType . '-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';

            switch ($exportType) {
                case 'domain-ran':
                case 'domain-paco':
                case 'domain-volte':
                case 'domain-cloud':
                case 'domain-vas':
                case 'domain-cscore':
                    $domain = strtoupper(str_replace('domain-', '', $exportType));
                    if ($domain === 'CSCORE') {
                        $domain = 'CSCORE';
                    }
                    $headers  = [
                         'Domain',
                        'HPSM_TT',
                        'Start_Date',
                        'HPSM_Date',
                        'CCTT_Date',
                        'Category',
                        'SubCat',
                        'Impact',
                        'Priority',
                        'Node',
                        'Vendor',
                        'Circle',
                        'Zone',
                        'RCA',
                        'Primary',
                        'Secondary',
                        'ProbType',
                        'Issue Content',
                        'RFO',
                        'SMS',
                        'AlarmID',
                        'CreatedBy',
                        'UpdatedBy',
                        'Resolution',
                        'Description',


                    ];
                    //$headers = ['Domain','HPSM_TT','Start_Date','HPSM_Date','CCTT_Date','Category','SubCat','Impact','Priority','Node','Vendor','Circle','Zone','RCA Primary','Secondary ProbType',	'Issue Content'	,'RFO','SMS','AlarmID','CreatedBy','UpdatedBy','Resolution','Description','Remarks Act Taken SMS','Remote Resolvable Flag','ETR',POA Action Comments];
                    $rows = $this->exportOpenDomainAlarms($domain, $alarmIds);
                    $filename = strtolower($domain) . '-open-p1p2-' . date('Y-m-d') . '.csv';
                    break;

                case 'total-p1p2-tt':
                    // $headers = ['HPSM TT', 'Domain', 'Priority', 'Degraded Priority', 'Status', 'Service Impact', 'Created At'];
                     $headers  = [
                        'Domain',
                        'HPSM_TT',
                        'Start_Date',
                        'HPSM_Date',
                        'CURRENT_STATUS',
                        'CCTT_Date',
                        'Category',
                        'SubCat',
                        'Impact',
                        'Priority',
                        'Node',
                        'Vendor',
                        'Circle',
                        'Zone',
                        'RCA',
                        'Primary',
                        'Secondary',
                        'ProbType',
                        'Issue Content',
                        'RFO',
                        'SMS',
                        'AlarmID',
                        'CreatedBy',
                        'UpdatedBy',
                        'Resolution',
                        'Description',


                    ];
                    $rows = $this->exportClosedP1P2Alarms($startDate, $endDate, $domains, $alarmIds);
                    $filename = 'total-p1p2-tt-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'total-expected-call':
                      $headers = $this->exportCallDetailHeaders();
                    $rows = $this->exportExpectedCallRows($startDate, $endDate, $domains, $alarmIds);
                    $filename = 'total-expected-call-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'incident-sla-count':
                    $headers = ['HPSM TT', 'SDTT ID', 'Domain', 'Circle', 'TT Created At', 'First Attended Call At', 'Minutes To First Call', 'SLA Status'];
                    $rows = $this->exportIncidentSlaRows($startDate, $endDate, $domains, $alarmIds);
                    $filename = 'incident-sla-count-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'calls-attempted':
                    $headers = ['HPSM TT', 'Domain', 'Event', 'Call Duration (sec)', 'Created At'];
                    $rows = $this->exportCallHistoryRows($startDate, $endDate, $domains);
                    $filename = 'calls-attempted-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'calls-attended':
                    $headers = ['HPSM TT', 'Domain', 'Event', 'Call Duration (sec)', 'Created At'];
                    $rows = $this->exportCallHistoryRows($startDate, $endDate, $domains, true);
                    $filename = 'calls-attended-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'cb-pct':
                    $headers = ['Metric', 'Numerator', 'Denominator', 'Percentage'];
                    $rows = [
                        ['C/B % (Calls Attempted / Total Expected Call)', (int) $metrics['calls_attempted'], (int) $metrics['total_expected_call'], $this->calcRatioPct($metrics['calls_attempted'], $metrics['total_expected_call']) . '%'],
                    ];
                    $filename = 'cb-percentage-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'dc-pct':
                    $headers = ['Metric', 'Numerator', 'Denominator', 'Percentage'];
                    $rows = [
                        ['D/C % (Calls Attended / Calls Attempted)', (int) $metrics['calls_attended'], (int) $metrics['calls_attempted'], $this->calcRatioPct($metrics['calls_attended'], $metrics['calls_attempted']) . '%'],
                    ];
                    $filename = 'dc-percentage-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'ea-pct':
                    $headers = ['Metric', 'Numerator (E)', 'Denominator (A)', 'Percentage'];
                    $rows = [
                        ['E/A % (TT SLA % = Within SLA / Total P1P2 TT)', $incidentSlaCount, $totalP1P2TT, $this->calcRatioPct($incidentSlaCount, $totalP1P2TT) . '%'],
                    ];
                    $filename = 'ea-percentage-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'call-conversion-ratio':
                    $headers = ['HPSM TT', 'SDTT ID', 'Domain', 'Circle', 'Expected Calls', 'Calls Attended', 'Attended %', 'Bucket'];
                    $rows = $this->exportAttendantPctRows($startDate, $endDate, $domains, $alarmIds);
                    $filename = 'call-conversion-ratio-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'call-attendant-snoc':
                    $headers = ['HPSM TT', 'SDTT ID', 'Domain', 'Circle', 'Expected Calls', 'Calls Attended', 'Attended %', 'Bucket'];
                    $rows = $this->exportAttendantPctRows($startDate, $endDate, $domains, $alarmIds, 'snoc');
                    $filename = 'call-attendant-snoc-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'call-attendant-cog':
                    $headers = ['HPSM TT', 'SDTT ID', 'Domain', 'Circle', 'Expected Calls', 'Calls Attended', 'Attended %', 'Bucket'];
                    $rows = $this->exportAttendantPctRows($startDate, $endDate, $domains, $alarmIds, 'cog');
                    $filename = 'call-attendant-cog-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'call-attendant-circle':
                    $headers = ['HPSM TT', 'SDTT ID', 'Domain', 'Circle', 'Expected Calls', 'Calls Attended', 'Attended %', 'Bucket'];
                    $rows = $this->exportAttendantPctRows($startDate, $endDate, $domains, $alarmIds, 'circle');
                    $filename = 'call-attendant-circle-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'circle-wise-call-attendant':
                    $headers = ['Circle', 'Expected Calls', 'Calls Attended', 'Attended %', 'Bucket'];
                    $rows = $this->exportCircleWiseAttendantRows($startDate, $endDate, $domains, $alarmIds);
                    $filename = 'circle-wise-call-attendant-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                case 'compliance-pct':
                    $headers = ['Date', 'P1P2 TT', 'Calls Attempted', 'Calls Attended', 'Calls Not Attended', 'Compliance %', 'Non-Compliance %'];
                    foreach ($dayWise as $row) {
                        $rows[] = [
                            $row['date'],
                            $row['p1p2_tt'],
                            $row['calls_attempted'],
                            $row['calls_attended'],
                            $row['calls_not_attended'],
                            $row['compliance_pct'] . '%',
                            $row['non_compliance_pct'] . '%',
                        ];
                    }
                    $rows[] = [
                        'Total',
                        $totalP1P2TT,
                        (int) $metrics['calls_attempted'],
                        (int) $metrics['calls_attended'],
                        (int) $metrics['calls_not_attended'],
                        (int) $metrics['compliance_pct'] . '%',
                        (int) $metrics['non_compliance_pct'] . '%',
                    ];
                    $filename = 'compliance-percentage-' . $startDate->format('Y-m-d') . '-to-' . $endDate->format('Y-m-d') . '.csv';
                    break;

                default:
                    return $this->commonController->response('error', 'Invalid export type.', [], 422);
            }

            return $this->streamCsvResponse($filename, $headers, $rows);
        } catch (\Throwable $e) {
            Log::error('exportComplianceCsv: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return $this->commonController->response('error', 'Failed to export CSV: ' . $e->getMessage(), [], 500);
        }
    }

    private function streamCsvResponse(string $filename, array $headers, array $rows)
    {
        $callback = function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers);
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        };

        return Response::stream($callback, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }

    private function exportOpenDomainAlarms(string $domain, array $alarmIds): array
    {
        return DB::table('p1p2_alarms_tbl')
            ->select(
            'Domain',
            'MTX_HPSM_TT',
            'MTX_ALARM_START_DATE',
            'MTX_HPSM_TT_CREATION_DATE',
            'CREATED_AT',
            'CATEGORY',
            'Sub_Category',
            'MTX_SERVICE_IMPACT',
            'MTX_PRIORITY',
            'MTX_NODE_NAME',
            'MTX_VENDOR',
            'MTX_SPAN_CIR_NAME',
            'MTX_ZONE',
            'rca_name',
            'assignment',
            'Sec_Assignment',
            'problem_type',
            'Issue_Content',
            'MTX_RFO',
            'Impact_Sms',
            'MTX_ALARM_ID',
            'CREATED_BY',
            'UPDATED_BY',
            'Resolution',
            'MTX_ALARM_ISSUES_DETAILS',
            )
            ->where('CURRENT_STATUS', 'OPEN')
            ->where('Domain', $domain)
            ->where('MTX_SERVICE_IMPACT', 'SA')
            ->where(function ($q) {
                $q->whereIn('priority_by_p', ['P1', 'P2'])
                    ->orWhereIn('degraded_priority', ['P1', 'P2']);
            })
            ->whereNotIn('id', $alarmIds)
            ->orderByDesc('CREATED_AT')
            ->get()
            ->map(function ($row) {
                return [
                $row->Domain,
                $row->MTX_HPSM_TT,
                $row->MTX_ALARM_START_DATE,
                $row->MTX_HPSM_TT_CREATION_DATE,
                $row->CREATED_AT,
                $row->CATEGORY,
                $row->Sub_Category,
                $row->MTX_SERVICE_IMPACT,
                $row->MTX_PRIORITY,
                $row->MTX_NODE_NAME,
                $row->MTX_VENDOR,
                $row->MTX_SPAN_CIR_NAME,
                $row->MTX_ZONE,
                $row->rca_name,
                $row->assignment,
                $row->Sec_Assignment,
                $row->problem_type,
                $row->Issue_Content,
                $row->MTX_RFO,
                $row->Impact_Sms,
                $row->MTX_ALARM_ID,
                $row->CREATED_BY,
                $row->UPDATED_BY,
                $row->Resolution,
                $row->MTX_ALARM_ISSUES_DETAILS,
                ];
            })
            ->toArray();
    }

    private function exportClosedP1P2Alarms(Carbon $startDate, Carbon $endDate, array $domains, array $alarmIds): array
    {
        return $this->closedP1P2Query($startDate, $endDate, $domains, $alarmIds)
                ->select(
                'a.Domain',
                'a.MTX_HPSM_TT',
                'a.MTX_ALARM_START_DATE',
                'a.MTX_HPSM_TT_CREATION_DATE',
                'a.CURRENT_STATUS',
                'a.CREATED_AT',
                'a.CATEGORY',
                'a.Sub_Category',
                'a.MTX_SERVICE_IMPACT',
                'a.MTX_PRIORITY',
                'a.MTX_NODE_NAME',
                'a.MTX_VENDOR',
                'a.MTX_SPAN_CIR_NAME',
                'a.MTX_ZONE',
                'a.rca_name',
                'a.assignment',
                'a.Sec_Assignment',
                'a.problem_type',
                'a.Issue_Content',
                'a.MTX_RFO',
                'a.Impact_Sms',
                'a.MTX_ALARM_ID',
                'a.CREATED_BY',
                'a.UPDATED_BY',
                'a.Resolution',
                'a.MTX_ALARM_ISSUES_DETAILS',
                )
            ->orderByDesc('a.CREATED_AT')
            ->get()
            ->map(function ($row) {
                return [
                  $row->Domain,
                    $row->MTX_HPSM_TT,
                    $row->MTX_ALARM_START_DATE,
                    $row->MTX_HPSM_TT_CREATION_DATE,
                    $row->CURRENT_STATUS,
                    $row->CREATED_AT,
                    $row->CATEGORY,
                    $row->Sub_Category,
                    $row->MTX_SERVICE_IMPACT,
                    $row->MTX_PRIORITY,
                    $row->MTX_NODE_NAME,
                    $row->MTX_VENDOR,
                    $row->MTX_SPAN_CIR_NAME,
                    $row->MTX_ZONE,
                    $row->rca_name,
                    $row->assignment,
                    $row->Sec_Assignment,
                    $row->problem_type,
                    $row->Issue_Content,
                    $row->MTX_RFO,
                    $row->Impact_Sms,
                    $row->MTX_ALARM_ID,
                    $row->CREATED_BY,
                    $row->UPDATED_BY,
                    $row->Resolution,
                    $row->MTX_ALARM_ISSUES_DETAILS,
                ];
            })
            ->toArray();
    }

    private function exportCallHistoryRows(Carbon $startDate, Carbon $endDate, array $domains, bool $attendedOnly = false): array
    {
        $query = $this->callHistoryBaseQuery($startDate, $endDate, $domains)
            ->select('HPSM_TT', 'Domain', 'event', 'call_duration', 'created_at')
            ->orderByDesc('created_at');

        if ($attendedOnly) {
            $query->whereRaw($this->isCallAttendedSql());
        }

        return $query->get()
            ->map(function ($row) {
                return [
                    $row->HPSM_TT,
                    $row->Domain,
                    $row->event,
                    $row->call_duration,
                    $row->created_at,
                ];
            })
            ->toArray();
    }



    private function exportCallDetailRows(
        Carbon $startDate,
        Carbon $endDate,
        array $domains,
        array $alarmIds,
        array $filters = []
    ): array {
        $requireCalls = (bool) ($filters['require_calls'] ?? false);
        $requireAttended = (bool) ($filters['require_attended'] ?? false);
        $insightLevels = $filters['insight_levels'] ?? null;
        $attendedSql = $this->isCallAttendedSql();

        $alarms = $this->closedP1P2Query($startDate, $endDate, $domains, $alarmIds)
            ->select(
                'a.Domain',
                'a.MTX_HPSM_TT',
                'a.MTX_UT_ID',
                'a.MTX_ALARM_START_DATE',
                'a.MTX_ALARM_START_TIME',
                'a.MTX_ALARM_END_DATE',
                'a.MTX_ALARM_END_TIME',
                'a.MTX_SPAN_CIR_NAME',
                'a.MTX_SERVICE_IMPACT',
                'a.priority_by_p',
                'a.degraded_priority',
                'a.MTX_HPSM_TT_CREATION_DATE',
                'a.CREATED_AT',
                'a.CREATED_TIME',
                'a.MTX_ZONE',
                'a.Impact_Sms',
                'a.CREATED_BY',
                'a.closure_code'
            )
            ->orderByDesc('a.CREATED_AT')
            ->get();

        $callHistoryGrouped = $this->loadCallHistoryGroupedByUtId($startDate, $endDate, $domains);
        $rows = [];

        foreach ($alarms as $alarm) {
            $callHistories = $callHistoryGrouped->get($alarm->MTX_UT_ID, collect());

            if ($requireCalls && $callHistories->isEmpty()) {
                continue;
            }

            if ($requireAttended) {
                $hasAttended = $callHistories->contains(function ($call) use ($attendedSql) {
                    $event = strtolower(trim((string) ($call->event ?? '')));
                    return str_contains($event, 'connect') && $this->callDurationSeconds($call->call_duration) > 0;
                });

                if (!$hasAttended) {
                    continue;
                }
            }

            if (is_array($insightLevels) && !empty($insightLevels)) {
                $normalizedLevels = array_map(function ($level) {
                    return strtoupper(trim((string) $level));
                }, $insightLevels);

                $hasInsightLevel = $callHistories->contains(function ($call) use ($normalizedLevels) {
                    return in_array(strtoupper(trim((string) ($call->person_level ?? ''))), $normalizedLevels, true);
                });

                if (!$hasInsightLevel) {
                    continue;
                }
            }

            $downTimeStart = trim(implode(' ', array_filter([
                $alarm->MTX_ALARM_START_DATE ?? '',
                $alarm->MTX_ALARM_START_TIME ?? '',
            ])));
            $upTime = trim(implode(' ', array_filter([
                $alarm->MTX_ALARM_END_DATE ?? '',
                $alarm->MTX_ALARM_END_TIME ?? '',
            ])));
            $lastCall = $callHistories->sortByDesc('created_at')->first();


            $expectedCalls = $this->calculateExpectedCallsForAlarm($alarm, $callHistories);

            $row = [
                $alarm->Domain,
                $alarm->MTX_HPSM_TT,
                $alarm->MTX_UT_ID ?? '',
                $downTimeStart !== '' ? $downTimeStart : '-',
                $upTime !== '' ? $upTime : '-',
                $alarm->MTX_SPAN_CIR_NAME ?? '-',
                $alarm->MTX_SERVICE_IMPACT ?? '-',
                $this->resolveAlarmPriority($alarm),
                $alarm->MTX_HPSM_TT_CREATION_DATE ?? '-',
                $this->formatExportDateTime($alarm->CREATED_AT ?? $alarm->CREATED_TIME ?? null),
                $alarm->MTX_ZONE ?? '-',
                $alarm->Impact_Sms ?? '-',
                $alarm->CREATED_BY ?? '-',
                $callHistories->isNotEmpty()
                    ? $this->formatExportDateTime($callHistories->first()->created_at ?? null)
                    : '-',
                $callHistories->count(),
                $lastCall
                    ? $this->formatExportDateTime($lastCall->created_at ?? null)
                    : '-',
                '',
                $alarm->closure_code ?? '-',
                $expectedCalls,
            ];

            $rows[] = array_merge($row, $this->buildLevelExportColumns($callHistories));
        }

        return $rows;
    }

    private function exportExpectedCallRows(Carbon $startDate, Carbon $endDate, array $domains, array $alarmIds): array
    {
        return $this->exportCallDetailRows($startDate, $endDate, $domains, $alarmIds);
    }

     private function exportCallDetailHeaders(): array
    {
        $headers = [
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
            'Last Call Attempt Time',
            'Within SLA Meet',
            'Closure Code',
            'Expected Calls', // NEW COLUMN
        ];
        

        for ($i = 1; $i <= 14; $i++) {
            $headers[] = "Level {$i}";
        }

        return $headers;
    }


     private function loadCallHistoryGroupedByUtId(Carbon $startDate, Carbon $endDate, array $domains)
    {
        return DB::table('p1p2_call_history')
            ->select(
                'SDTT_ID',
                'HPSM_TT',
                'person_level',
                'B_PARTY_NAME',
                'B_PARTY_NUMBER',
                'call_duration',
                'created_at',
                'event',
                'agent_pickup_time',
                'caller_pickup_time',
                'desk_caller_name'
            )
            ->whereBetween('created_at', [$startDate, $endDate])
            ->whereIn('Domain', $domains)
            ->where(function ($q) {
                $q->where('is_test_call', 0)->orWhereNull('is_test_call');
            })
            ->orderBy('created_at', 'asc')
            ->get()
            ->groupBy('SDTT_ID');
    }


     private function resolveAlarmPriority($alarm): string
    {
        $degraded = strtoupper(trim((string) ($alarm->degraded_priority ?? '')));
        if (in_array($degraded, ['P1', 'P2'], true)) {
            return $degraded;
        }

        return strtoupper(trim((string) ($alarm->priority_by_p ?? '')));
    }


     private function formatExportDateTime($value): string
    {
        if (empty($value)) {
            return '-';
        }

        try {
            return Carbon::parse($value)->setTimezone('Asia/Kolkata')->format('d-m-Y H:i:s');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

       private function buildLevelExportColumns($callHistories): array
    {
        $columns = [];

        for ($i = 1; $i <= 14; $i++) {
            $lvlKey = "L{$i}";
            $callRowsForLevel = $callHistories->filter(function ($row) use ($lvlKey) {
                return strtoupper(trim((string) ($row->person_level ?? ''))) === $lvlKey;
            });

            if ($callRowsForLevel->isEmpty()) {
                $columns[] = '-';
                continue;
            }

            $combined = [];

            foreach ($callRowsForLevel as $row) {
                $duration = $this->callDurationSeconds($row->call_duration);
                $status = $duration > 0 ? 'Received' : 'Not Received';

                $combined[] = implode(' | ', array_filter([
                    $row->B_PARTY_NAME ?? '',
                    $duration . ' Sec',
                    $row->B_PARTY_NUMBER ?? '',
                    $this->formatExportDateTime($row->created_at ?? null),
                    "Status: {$status}",
                    !empty($row->agent_pickup_time) ? 'First Attempt: ' . $this->formatExportDateTime($row->agent_pickup_time) : null,
                    !empty($row->caller_pickup_time) ? 'Last Attempt: ' . $this->formatExportDateTime($row->caller_pickup_time) : null,
                    !empty($row->desk_caller_name) ? 'Caller: ' . $row->desk_caller_name : null,
                ]));
            }

            $columns[] = implode(' || ', $combined);
        }

        return $columns;
    }

    private function p1ExpectedLevels(): array
    {
        return ['L1', 'L2', 'L3', 'L4', 'L5', 'L8', 'L9', 'L11', 'L12'];
    }

    private function p2FixedLevels(): array
    {
        return ['L1', 'L2', 'L3', 'L5'];
    }

    private function parseFirst2gSitesFromImpactSms(?string $sms): int
    {
        if (empty($sms)) {
            return 0;
        }

        if (preg_match('/(\d+)\s*2G/i', trim($sms), $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    private function isLevelTriggered($callHistories, string $level): bool
    {
        $level = strtoupper(trim($level));

        return $callHistories->contains(function ($call) use ($level) {
            return strtoupper(trim((string) ($call->person_level ?? ''))) === $level;
        });
    }

    /**
     * Per-ticket expected count at each L1–L14.
     * P2: L1,L2,L3,L5 always; L6 when triggered; L7 mirrors L6.
     * P1: L1–L5,L8,L9,L11,L12 always; L6/L7 = 0; L13/L14 when Impact SMS 2G sites > 100.
     */
    private function buildExpectedLevelCountsForAlarm($alarm, $callHistories): array
    {
        $counts = [];
        for ($i = 1; $i <= 14; $i++) {
            $counts["L{$i}"] = 0;
        }

        $priority = $this->resolveAlarmPriority($alarm);

        if ($priority === 'P2') {
            foreach ($this->p2FixedLevels() as $level) {
                $counts[$level] = 1;
            }

            $l6Triggered = $this->isLevelTriggered($callHistories, 'L6');
            $counts['L6'] = $l6Triggered ? 1 : 0;
            $counts['L7'] = $counts['L6'];

            return $counts;
        }

        if ($priority === 'P1') {
            foreach ($this->p1ExpectedLevels() as $level) {
                $counts[$level] = 1;
            }

            $counts['L6'] = 0;
            $counts['L7'] = 0;

            $sites2g = $this->parseFirst2gSitesFromImpactSms($alarm->Impact_Sms ?? '');
            if ($sites2g > 100) {
                $counts['L13'] = 1;
                $counts['L14'] = 1;
            }

            return $counts;
        }

        return $counts;
    }

    private function calculateExpectedCallsForAlarm($alarm, $callHistories): int
    {
        return array_sum($this->buildExpectedLevelCountsForAlarm($alarm, $callHistories));
    }

    private function calculateTotalExpectedCall(
        Carbon $startDate,
        Carbon $endDate,
        array $domains,
        array $alarmIds
    ): int {
        $alarms = $this->closedP1P2Query($startDate, $endDate, $domains, $alarmIds)
            ->select(
                'a.MTX_UT_ID',
                'a.priority_by_p',
                'a.degraded_priority',
                'a.Impact_Sms'
            )
            ->get();

        if ($alarms->isEmpty()) {
            return 0;
        }

        $callHistoryGrouped = $this->loadCallHistoryGroupedByUtId($startDate, $endDate, $domains);
        $total = 0;

        foreach ($alarms as $alarm) {
            $callHistories = $callHistoryGrouped->get($alarm->MTX_UT_ID, collect());
            $total += $this->calculateExpectedCallsForAlarm($alarm, $callHistories);
        }

        return $total;
    }

}

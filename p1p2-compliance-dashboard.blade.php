@extends('layouts.app')
@section('title','Dashboard')

@section('mapPageCSS')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<link rel="stylesheet" href="{{url('public/css/mapview.css')}}">
<link rel="stylesheet" href="{{url('public/css/p1p2dashboard.css')}}">
<style>
  .main-container-wrapper {
    background-color: #FFF !important;
  }

  .network-box {
    background: #ffffff;
    border-radius: 10px;
    padding: 14px 16px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    transition: 0.2s ease;
    height: 100%;
  }

  .network-box:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.12);
  }

  .network-box .title {
    font-size: 13px;
    font-weight: 600;
    color: #6b7280;
    margin-bottom: 6px;
  }

  .network-box .values {
    font-size: 14px;
    font-weight: 700;
    color: #111827;
  }

  .network-link {
    text-decoration: none;
    color: inherit;
    display: block;
  }

  /* Color coding */
  .network-box .values span:first-child {
    color: #e53935;
    /* P1 */
  }

  .network-box .values span:last-child {
    color: #28a745;
    /* P2 */
  }

  /* Color coding */
  .network-box .values span:first-child {
    color: #e53935;
  }

  .network-box .values span:last-child {
    color: #28a745;
  }

  .date-box {
    display: flex;
    flex-direction: column;
    justify-content: center;
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    padding: 4px 8px;
    min-width: 110px;
    cursor: pointer;
    transition: 0.2s;
  }

  .date-box:hover {
    border-color: #2d7ff9;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
  }

  .date-box input {
    border: none;
    outline: none;
    font-size: 12px;
    font-weight: 600;
    background: transparent;
    cursor: pointer;
    padding: 0;
  }

  .date-label {
    font-size: 9px;
    color: #6b7280;
    line-height: 1;
  }

  .date-inner {
    display: flex;
    align-items: center;
    gap: 6px;
  }

  .date-inner i {
    font-size: 12px;
    color: #6b7280;
  }

  .date-box {
    display: flex;
    align-items: center;
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    padding: 4px 8px;
    min-width: 120px;
    cursor: pointer;
    transition: 0.2s;
  }

  .date-box:hover {
    border-color: #2d7ff9;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
  }

  .date-box input {
    border: none;
    outline: none;
    font-size: 12px;
    font-weight: 600;
    background: transparent;
    cursor: pointer;
    padding: 0;
  }

  .date-label {
    font-size: 9px;
    color: #6b7280;
    line-height: 1;
  }

  .network-box {
    position: relative;
    padding: 15px;
  }

  /* .trend-badge {
    position: absolute;
    top: 0px;
    right: 0px;
    font-size: 16px;
  } */

  .trend-badge.down {
    color: #000;
  }

  .download-badge {
    cursor: pointer;
  }

  .download-badge:hover {
    opacity: 0.75;
  }
</style>
@endsection

@section('content')

<div class="container-fluid main-container-wrapper p-2">
  <!-- Page Title -->
  <div class="page-title-bar">
    <div>
      <h1 class="page-title">TT Performance Overview</h1>
      <p class="page-subtitle" id="pageSubtitle">Tracking P1P2 call compliance — loading…</p>
    </div>
    <div class="date-filter-premium d-flex align-items-center gap-2">

      <!-- Start Date -->
      <div class="date-box" id="startDateBox">
        <div class="date-inner">
          <div>
            <span class="date-label">Start Date</span>
            <input type="text" id="startDate" readonly>
          </div>
          <i class="fas fa-calendar-alt"></i>
        </div>
      </div>

      <!-- End Date -->
      <div class="date-box" id="endDateBox">
        <div class="date-inner">
          <div>
            <span class="date-label">End Date</span>
            <input type="text" id="endDate" readonly>
          </div>
          <i class="fas fa-calendar-alt"></i>
        </div>
      </div>

    </div>
  </div>
  <!-- ── TOP NETWORK BOXES ── -->
  <div class="row g-3 mb-3">

    <div class="col-xl-2 col-md-4 col-sm-6">

      <div class="network-box">
        <div class="d-flex align-items-start justify-content-between">
          <div class="title">RAN</div>
          <span class="trend-badge  download-badge" data-export-type="domain-ran" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>
        <div class="values" id="domain-ran">
          <span class="p1-count">P1 (0)</span> | <span class="p2-count">P2 (0)</span>
        </div>
      </div>

    </div>

    <div class="col-xl-2 col-md-4 col-sm-6">
      <!-- <a href="javascript:;" target="_blank" class="network-link"> -->
      <div class="network-box">
        <div class="d-flex align-items-start justify-content-between">
          <div class="title">PACO</div>
          <span class="trend-badge  download-badge" data-export-type="domain-paco" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>
        <div class="values" id="domain-paco">
          <span class="p1-count">P1 (0)</span> | <span class="p2-count">P2 (0)</span>
        </div>
      </div>

    </div>

    <div class="col-xl-2 col-md-4 col-sm-6">
      <!-- <a href="javascript:;" target="_blank" class="network-link"> -->
      <div class="network-box">
        <div class="d-flex align-items-start justify-content-between">
          <div class="title">VOLTE</div>
          <span class="trend-badge  download-badge" data-export-type="domain-volte" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>

        <div class="values" id="domain-volte">
          <span class="p1-count">P1 (2)</span> | <span class="p2-count">P2 (0)</span>
        </div>
      </div>

    </div>

    <div class="col-xl-2 col-md-4 col-sm-6">

      <div class="network-box">
        <div class="d-flex align-items-start justify-content-between">
          <div class="title">CLOUD</div>
          <span class="trend-badge  download-badge" data-export-type="domain-cloud" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>

        <div class="values" id="domain-cloud">
          <span class="p1-count">P1 (0)</span> | <span class="p2-count">P2 (0)</span>
        </div>
      </div>

    </div>

    <div class="col-xl-2 col-md-4 col-sm-6">

      <div class="network-box">
        <div class="d-flex align-items-start justify-content-between">
          <div class="title">VAS</div>
          <span class="trend-badge  download-badge" data-export-type="domain-vas" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>

        <div class="values" id="domain-vas">
          <span class="p1-count">P1 (0)</span> | <span class="p2-count">P2 (0)</span>
        </div>
      </div>

    </div>

    <div class="col-xl-2 col-md-4 col-sm-6">

      <div class="network-box">
        <div class="d-flex align-items-start justify-content-between">
          <div class="title">CSORE</div>
          <span class="trend-badge  download-badge" data-export-type="domain-cscore" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>

        <div class="values" id="domain-cscore">
          <span class="p1-count">P1 (0)</span> | <span class="p2-count">P2 (0)</span>
        </div>
      </div>

    </div>

  </div>
  <!-- ── STAT CARDS ── -->
  <div class="row g-3 mb-3">
    <div class="col">
      <div class="stat-card blue">
        <div class="d-flex align-items-start">
          <div class="stat-header">Total P1P2 TT - A</div>
          <span class="trend-badge  download-badge" data-export-type="total-p1p2-tt" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>
        <div class="stat-body">
          <div class="icon-box blue-bg">
            <i class="fas fa-ticket-alt"></i>
          </div>
          <div class="val" id="stat-total-p1p2-tt" style="color:#2d7ff9">0</div>
        </div>
        <!-- <div class="trend">
          vs Prev 7 Days
          <span class="trend-badge down" id="trend-total-p1p2-tt">
            <i class="fa fa-download"></i>
            <span class="trend-val">0%</span>
          </span>
        </div> -->
      </div>
    </div>
    <div class="col">
      <div class="stat-card blue">
        <div class="d-flex align-items-start">
          <div class="stat-header">Total Expected Call - B</div>
          <span class="trend-badge  download-badge" data-export-type="total-expected-call" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>
        <div class="stat-body">
          <div class="icon-box blue-bg">
            <i class="fa fa-phone"></i>
          </div>
          <div class="val" id="stat-total-expected-call" style="color:#2d7ff9">0</div>
        </div>
        <!-- <div class="trend">
          vs Prev 7 Days
          <span class="trend-badge down" id="trend-total-expected-call">
            <i class="fa fa-download"></i>
            <span class="trend-val">0%</span>
          </span>
        </div> -->
      </div>
    </div>
    <div class="col">
      <div class="stat-card green">
        <div class="d-flex align-items-start">
          <div class="stat-header">Calls Attempted - C </div>
          <span class="trend-badge  download-badge" data-export-type="calls-attempted" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>
        <div class="stat-body">
          <div class="icon-box green-bg">
            <i class="fa fa-phone-volume"></i>
          </div>
          <div class="val" id="stat-calls-attempted" style="color:#28a745">0</div>
        </div>
        <!-- <div class="trend">
          vs Prev 7 Days
          <span class="trend-badge up" id="trend-calls-attempted">
            <i class="fa fa-arrow-up"></i>
            <span class="trend-val">0%</span>
          </span>
        </div> -->
      </div>
    </div>

    <div class="col">
      <div class="stat-card blue">
        <div class="d-flex align-items-start">
          <div class="stat-header">Calls Attended - D </div>
          <span class="trend-badge  download-badge" data-export-type="calls-attended" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>

        <div class="stat-body">
          <div class="icon-box blue-bg">
            <i class="fa fa-phone-alt"></i>
          </div>
          <div class="val" id="stat-calls-attended" style="color:#2d7ff9">0</div>
        </div>
        <!-- <div class="trend">
          vs Prev 7 Days
          <span class="trend-badge up" id="trend-calls-attended">
            <i class="fa fa-arrow-up"></i>
            <span class="trend-val">0%</span>
          </span>
        </div> -->
      </div>
    </div>


    <div class="col">
      <div class="stat-card blue">
        <div class="d-flex align-items-start">
          <div class="stat-header">Total Incident SLA count - E</div>
          <span class="trend-badge  download-badge" data-export-type="incident-sla-count" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>

        <div class="stat-body">
          <div class="icon-box blue-bg">
            <i class="fa fa-check-circle"></i>
          </div>
          <div class="val" id="stat-incident-sla-count" style="color:#2d7ff9">0</div>
        </div>
        <!-- <div class="trend">
          vs Prev 7 Days
          <span class="trend-badge up" id="trend-calls-attended">
            <i class="fa fa-arrow-up"></i>
            <span class="trend-val">0%</span>
          </span>
        </div> -->
      </div>
    </div>

    <div class="col">
      <div class="stat-card orange">
        <div class="d-flex align-items-start">
          <div class="stat-header"> % Calls Attempted -(C/B)</div>
          <span class="trend-badge  download-badge" data-export-type="cb-pct" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>

        <div class="stat-body">
          <div class="icon-box orange-bg">
            <i class="fa fa-percent"></i>
          </div>
          <div class="val" id="stat-cb-pct" style="color:#ff9800">0%</div>
        </div>
        <!-- <div class="trend">
          vs Prev 7 Days
          <span class="trend-badge down" id="trend-calls-not-attended">
            <i class="fa fa-download"></i>
            <span class="trend-val">0%</span>
          </span>
        </div> -->
      </div>
    </div>

    <div class="col">
      <div class="stat-card orange">
        <div class="d-flex align-items-start">
          <div class="stat-header"> % Calls Attended -(D/C)</div>
          <span class="trend-badge  download-badge" data-export-type="dc-pct" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>

        <div class="stat-body">
          <div class="icon-box orange-bg">
            <i class="fa fa-percent"></i>
          </div>
          <div class="val" id="stat-dc-pct" style="color:#ff9800">0%</div>
        </div>
        <!-- <div class="trend">
          vs Prev 7 Days
          <span class="trend-badge down" id="trend-calls-not-attended">
            <i class="fa fa-download"></i>
            <span class="trend-val">0%</span>
          </span>
        </div> -->
      </div>
    </div>


    <div class="col">
      <div class="stat-card orange">
        <div class="d-flex align-items-start">
          <div class="stat-header">SLA Compliance (%) -(E/A)</div>
          <span class="trend-badge  download-badge" data-export-type="ea-pct" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>

        <div class="stat-body">
          <div class="icon-box orange-bg">
            <i class="fa fa-percent"></i>
          </div>
          <div class="val" id="stat-ea-pct" style="color:#ff9800">0%</div>
        </div>
        <!-- <div class="trend">
          vs Prev 7 Days
          <span class="trend-badge down" id="trend-calls-not-attended">
            <i class="fa fa-download"></i>
            <span class="trend-val">0%</span>
          </span>
        </div> -->
      </div>
    </div>

    <!-- <div class="col">
      <div class="stat-card green">
        <div class="stat-header">Compliance %</div>
        <span class="trend-badge  download-badge" data-export-type="compliance-pct" title="Download CSV">
          <i class="fa fa-download"></i>
        </span>
        <div class="stat-body">
          <div class="icon-box green-bg">
            <i class="fa fa-check-circle"></i>
          </div>
          <div class="val" id="stat-compliance-pct" style="color:#28a745">0%</div>
        </div>
        <div class="trend">
          vs Prev 7 Days
          <span class="trend-badge up" id="trend-compliance-pct">
            <i class="fa fa-arrow-up"></i>
            <span class="trend-val">0%</span>
          </span>
        </div>
      </div>
    </div> -->

  </div>

  <!-- ── CHARTS ROW 1 ── -->
  <div class="row g-3 mb-3">
    <div class="col-md-4">
      <div class="chart-box">
        <div class="chart-title">Compliance Trend</div>
        <canvas id="Compliance-Non-Compliance" height="155"></canvas>
      </div>
    </div>
    <div class="col-md-4">
      <div class="chart-box">
        <div class="chart-title">Call Handling Efficiency (Day-wise)</div>
        <canvas id="callEfficiency" height="155"></canvas>
      </div>
    </div>
    <div class="col-md-4">
      <div class="chart-box">
        <div class="chart-title">SLA Performance (Within vs Out of SLA) - Based on TT</div>
        <canvas id="slaPerformance" height="155"></canvas>
      </div>
    </div>
  </div>
  <!-- ── CHARTS ROW 2 ── -->
  <div class="row g-3 align-items-stretch">
    <!-- Donut -->
    <div class="col-xl-3 col-md-4">
      <div class="chart-box h-100 d-flex flex-column">
        <div class="d-flex align-items-start justify-content-between">
          <div class="chart-title">Caller Insight</div>
          <span class="trend-badge download-badge" data-export-type="call-conversion-ratio" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>
        <div style="position:relative; flex:1; min-height:190px; display:flex; align-items:center; justify-content:center;">
          <canvas id="callRatio"></canvas>
        </div>
      </div>
    </div>
    <!-- nimesh 9 june -->
    <div class="col-xl-3 col-md-4">
      <div class="chart-box h-100 d-flex flex-column">
        <div class="d-flex align-items-start justify-content-between">
          <div class="chart-title">Call Attendant Insight(SNOC)</div>
          <span class="trend-badge download-badge" data-export-type="call-attendant-snoc" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>
        <div style="position:relative; flex:1; min-height:190px; display:flex; align-items:center; justify-content:center;">
          <canvas id="callAttendant"></canvas>
        </div>
      </div>
    </div>
    <!-- end of nimesh 9 june -->
      <div class="col-xl-3 col-md-4">
      <div class="chart-box h-100 d-flex flex-column">
        <div class="d-flex align-items-start justify-content-between">
          <div class="chart-title">Call Attendant Insight(COG)</div>
          <span class="trend-badge download-badge" data-export-type="call-attendant-cog" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>
        <div style="position:relative; flex:1; min-height:190px; display:flex; align-items:center; justify-content:center;">
          <canvas id="callAttendant1"></canvas>
        </div>
      </div>
    </div>
     <div class="col-xl-3 col-md-4">
      <div class="chart-box h-100 d-flex flex-column">
        <div class="d-flex align-items-start justify-content-between">
          <div class="chart-title">Call Attendant Insight(CIRCLE)</div>
          <span class="trend-badge download-badge" data-export-type="call-attendant-circle" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>
        <div style="position:relative; flex:1; min-height:190px; display:flex; align-items:center; justify-content:center;">
          <canvas id="callAttendant2"></canvas>
        </div>
      </div>
    </div>
    <!-- Bar+Line combo -->
    <div class="col-12 mt-2">
      <div class="chart-box h-100 d-flex flex-column">
        <div class="d-flex align-items-start justify-content-between">
          <div class="chart-title">Circle Wise Call Attendant </div>
          <span class="trend-badge download-badge" data-export-type="circle-wise-call-attendant" title="Download CSV">
            <i class="fa fa-download"></i>
          </span>
        </div>
        <div style="position:relative; flex:1; min-height:200px;">
          <canvas id="circleWiseAttended"></canvas>
        </div>
      </div>
    </div>
    <!-- Table -->
    <!-- <div class="col-xl-5 col-md-12">
      <div class="table-box h-100 d-flex flex-column">
        <div class="table-box-header d-flex align-items-center justify-content-between">
          <div class="chart-title" style="margin-bottom:0;">Day-wise Performance Summary</div>
          <span style="font-size:10px;font-weight:600;color:var(--text-muted);background:var(--body-bg);border:1px solid var(--border);border-radius:20px;padding:3px 10px;">7 Days</span>
        </div>
        <div class="table-scroll" style="flex:1;">
          <table class="custom-table">
            <thead>
              <tr>
                <th>Date</th>
                <th>
                  P1P2
                  <br>
                  TT
                </th>
                <th>
                  Calls
                  <br>
                  Attempted
                </th>
                <th>
                  Calls
                  <br>
                  Received
                </th>
                <th>
                  Within SLA
                  <br>
                  &lt;20 Mins
                </th>
                <th>
                  Out of SLA
                  <br>
                  &gt;20 Mins
                </th>
                <th>Compliance %</th>
                <th>Non-Comp %</th>
              </tr>
            </thead>
            <tbody id="dayWiseTableBody">
              <tr><td colspan="8" class="text-center text-muted">Loading…</td></tr>
            </tbody>
            <tfoot id="dayWiseTableFoot"></tfoot>
          </table>
        </div>
      </div>
    </div> -->
  </div>
</div>



@endsection

@section('pagejs')
@php
$apiBase = rtrim(config('constant.API_URL'), '/') . '/auth';
$domainCountsApi = $apiBase . '/compliance-domain-counts';
$complianceKpiApi = $apiBase . '/compliance-dashboard';
$complianceTrendApi = $apiBase . '/compliance-trend-chart';
$callEfficiencyApi = $apiBase . '/call-handling-efficiency-chart';
$slaPerformanceApi = $apiBase . '/sla-performance-chart';
$callConversionApi = $apiBase . '/call-conversion-ratio-chart';
$callAttendantInsightApi = $apiBase . '/call-attendant-insight-chart';
$circleWiseAttendantApi = $apiBase . '/circle-wise-call-attendant-chart';
$p1p2CallsTrendApi = $apiBase . '/p1p2-tt-calls-trend-chart';
$dayWiseSummaryApi = $apiBase . '/day-wise-performance-summary';
$complianceExportApi = $apiBase . '/compliance-dashboard-export';
@endphp
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script> <!-- Fixes .sortable -->
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script> <!-- Fixes .DataTable -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script> <!-- Fixes .select2 -->
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@0.7.0"></script>

<script>
  (function() {
    var DOMAIN_API_URL = @json($domainCountsApi);
    var COMPLIANCE_KPI_API = @json($complianceKpiApi);
    var COMPLIANCE_TREND_API = @json($complianceTrendApi);
    var CALL_EFFICIENCY_API = @json($callEfficiencyApi);
    var SLA_PERFORMANCE_API = @json($slaPerformanceApi);
    var CALL_CONVERSION_API = @json($callConversionApi);
    var CALL_ATTENDANT_INSIGHT_API = @json($callAttendantInsightApi);
    var CIRCLE_WISE_ATTENDANT_API = @json($circleWiseAttendantApi);
    var P1P2_CALLS_TREND_API = @json($p1p2CallsTrendApi);
    var DAY_WISE_SUMMARY_API = @json($dayWiseSummaryApi);
    var COMPLIANCE_EXPORT_API = @json($complianceExportApi);
    var REFRESH_MS = 300000;
    var pendingRequests = {
      dashboard: null,
      domain: null
    };
    var refreshTimer = null;
    var isDashboardLoading = false;

    function abortPendingRequest(key) {
      if (pendingRequests[key] && pendingRequests[key].readyState !== 4) {
        pendingRequests[key].abort();
      }
      pendingRequests[key] = null;
    }

    function formatApiDate(date) {
      if (!date) return null;
      var y = date.getFullYear();
      var m = String(date.getMonth() + 1).padStart(2, '0');
      var d = String(date.getDate()).padStart(2, '0');
      return y + '-' + m + '-' + d;
    }

    function formatNumber(n) {
      return Number(n || 0).toLocaleString('en-IN');
    }

    function updateBox(boxId, counts) {
      var box = document.getElementById(boxId);
      if (!box) return;
      counts = counts || {
        P1: 0,
        P2: 0
      };
      var p1 = box.querySelector('.p1-count');
      var p2 = box.querySelector('.p2-count');
      if (p1) p1.textContent = 'P1 (' + (counts.P1 || 0) + ')';
      if (p2) p2.textContent = 'P2 (' + (counts.P2 || 0) + ')';
    }

    function updateTrendBadge(badgeId, trend) {
      var el = document.getElementById(badgeId);
      if (!el || !trend) return;
      el.classList.remove('up', 'down');
      el.classList.add(trend.direction === 'up' ? 'up' : 'down');
      var icon = el.querySelector('i');
      if (icon) {
        icon.className = 'fa fa-arrow-' + (trend.direction === 'up' ? 'up' : 'down');
      }
      var valEl = el.querySelector('.trend-val');
      if (valEl) valEl.textContent = (trend.value || 0) + '%';
    }

    function getKpiDateParams() {
      var params = {};
      if (window.startPicker && window.startPicker.selectedDates[0]) {
        params.start_date = formatApiDate(window.startPicker.selectedDates[0]);
      }
      if (window.endPicker && window.endPicker.selectedDates[0]) {
        params.end_date = formatApiDate(window.endPicker.selectedDates[0]);
      }
      return params;
    }

    function downloadComplianceCsv(exportType) {
      if (!exportType) return;
      var params = getKpiDateParams();
      params.export_type = exportType;
      var query = $.param(params);
      window.location.href = COMPLIANCE_EXPORT_API + (query ? '?' + query : '');
    }

    function loadRanPacoCounts() {
      $.ajax({
        url: DOMAIN_API_URL,
        type: 'GET',
        dataType: 'json',
        success: function(res) {
          if (!res || res.status !== 'success' || !res.data) return;
          var domains = res.data.domainWisePriorityCount || {};
          updateBox('domain-ran', domains.RAN);
          updateBox('domain-paco', domains.PACO);
          updateBox('domain-volte', domains.VOLTE);
          updateBox('domain-cloud', domains.CLOUD);
          updateBox('domain-vas', domains.VAS);
          updateBox('domain-cscore', domains.CSCORE);
        },
        error: function(xhr) {
          console.error('Domain counts failed:', xhr.status, xhr.responseText);
        }
      });
    }

    function loadComplianceKpi() {
      $.ajax({
        url: COMPLIANCE_KPI_API,
        type: 'GET',
        data: getKpiDateParams(),
        dataType: 'json',
        success: function(res) {
          console.log(res);
          if (!res || res.status !== 'success' || !res.data || !res.data.kpi) return;
          var kpi = res.data.kpi;
          var trends = kpi.trends || {};

          var map = {
            'stat-total-p1p2-tt': formatNumber(kpi.total_p1p2_tt),
            'stat-total-expected-call': formatNumber(kpi.total_expected_call),
            'stat-calls-attempted': formatNumber(kpi.calls_attempted),
            'stat-calls-attended': formatNumber(kpi.calls_attended),
            'stat-calls-not-attended': formatNumber(kpi.calls_not_attended),
            'stat-incident-sla-count': formatNumber(kpi.incident_sla_count),
            'stat-cb-pct': (kpi.cb_pct || 0) + '%',
            'stat-dc-pct': (kpi.dc_pct || 0) + '%',
            'stat-ea-pct': (kpi.ea_pct || 0) + '%',
            'stat-compliance-pct': (kpi.compliance_pct || 0) + '%',
            'stat-non-compliance-pct': (kpi.non_compliance_pct || 0) + '%'
          };

          Object.keys(map).forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.textContent = map[id];
          });

          updateTrendBadge('trend-total-p1p2-tt', trends.total_p1p2_tt);
          updateTrendBadge('trend-total-expected-call', trends.total_expected_call);
          updateTrendBadge('trend-calls-attempted', trends.calls_attempted);
          updateTrendBadge('trend-calls-attended', trends.calls_attended);
          updateTrendBadge('trend-calls-not-attended', trends.calls_not_attended);
          updateTrendBadge('trend-compliance-pct', trends.compliance_pct);
          updateTrendBadge('trend-non-compliance-pct', trends.non_compliance_pct);

          if (res.data.dateRange && res.data.dateRange.subtitle) {
            var sub = document.getElementById('pageSubtitle');
            if (sub) sub.textContent = res.data.dateRange.subtitle;
          }
        },
        error: function(xhr) {
          console.error('Compliance KPI failed:', xhr.status, xhr.responseText);
        }
      });
    }

    function pctBadgeHtml(pct, isCompliance) {
      var p = parseInt(pct, 10) || 0;
      var cls = '';
      if (isCompliance) {
        cls = p >= 95 ? 'badge-success' : (p < 90 ? 'badge-danger' : '');
      } else {
        cls = p > 10 ? 'badge-danger' : (p === 0 ? 'badge-success' : '');
      }
      var text = p + '%';
      return cls ? '<span class="' + cls + '">' + text + '</span>' : text;
    }

    function renderDayWiseTable(rows, total) {
      var tbody = document.getElementById('dayWiseTableBody');
      var tfoot = document.getElementById('dayWiseTableFoot');
      if (!tbody) return;

      if (!rows || !rows.length) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted">No data</td></tr>';
        if (tfoot) tfoot.innerHTML = '';
        return;
      }

      tbody.innerHTML = rows.map(function(row) {
        return '<tr>' +
          '<td>' + (row.date || '') + '</td>' +
          '<td>' + formatNumber(row.p1p2_tt) + '</td>' +
          '<td>' + formatNumber(row.calls_attempted) + '</td>' +
          '<td>' + formatNumber(row.calls_attended) + '</td>' +
          '<td>' + formatNumber(row.within_sla) + '</td>' +
          '<td>' + formatNumber(row.out_of_sla) + '</td>' +
          '<td>' + pctBadgeHtml(row.compliance_pct, true) + '</td>' +
          '<td>' + pctBadgeHtml(row.non_compliance_pct, false) + '</td>' +
          '</tr>';
      }).join('');

      if (tfoot && total) {
        tfoot.innerHTML = '<tr>' +
          '<td>' + (total.date || 'Total') + '</td>' +
          '<td>' + formatNumber(total.p1p2_tt) + '</td>' +
          '<td>' + formatNumber(total.calls_attempted) + '</td>' +
          '<td>' + formatNumber(total.calls_attended) + '</td>' +
          '<td>' + formatNumber(total.within_sla) + '</td>' +
          '<td>' + formatNumber(total.out_of_sla) + '</td>' +
          '<td>' + pctBadgeHtml(total.compliance_pct, true) + '</td>' +
          '<td>' + pctBadgeHtml(total.non_compliance_pct, false) + '</td>' +
          '</tr>';
      }
    }

    function loadComplianceTrendChart() {
      return $.ajax({
        url: COMPLIANCE_TREND_API,
        type: 'GET',
        data: getKpiDateParams(),
        dataType: 'json'
      }).done(function(res) {
        if (!res || res.status !== 'success' || !res.data) return;
        if (window.updateComplianceTrendChart) {
          window.updateComplianceTrendChart(res.data);
        }
      });
    }

    function loadCallEfficiencyChart() {
      return $.ajax({
        url: CALL_EFFICIENCY_API,
        type: 'GET',
        data: getKpiDateParams(),
        dataType: 'json'
      }).done(function(res) {
        if (!res || res.status !== 'success' || !res.data) return;
        if (window.updateCallEfficiencyChart) {
          window.updateCallEfficiencyChart(res.data);
        }
      });
    }

    function loadSlaPerformanceChart() {
      return $.ajax({
        url: SLA_PERFORMANCE_API,
        type: 'GET',
        data: getKpiDateParams(),
        dataType: 'json'
      }).done(function(res) {
        if (!res || res.status !== 'success' || !res.data) return;
        if (window.updateSlaPerformanceChart) {
          window.updateSlaPerformanceChart(res.data);
        }
      });
    }

    function loadCallConversionChart() {
      return $.ajax({
        url: CALL_CONVERSION_API,
        type: 'GET',
        data: getKpiDateParams(),
        dataType: 'json'
      }).done(function(res) {
        if (!res || res.status !== 'success' || !res.data) return;
        if (window.updateAttendantInsightChart) {
          window.updateAttendantInsightChart('callRatio', res.data);
        }
      });
    }

    function loadCallAttendantInsightChart(type, chartKey) {
      return $.ajax({
        url: CALL_ATTENDANT_INSIGHT_API,
        type: 'GET',
        data: $.extend({}, getKpiDateParams(), { type: type }),
        dataType: 'json'
      }).done(function(res) {
        if (!res || res.status !== 'success' || !res.data) return;
        if (window.updateAttendantInsightChart) {
          window.updateAttendantInsightChart(chartKey, res.data);
        }
      });
    }

    function loadCircleWiseAttendantChart() {
      return $.ajax({
        url: CIRCLE_WISE_ATTENDANT_API,
        type: 'GET',
        data: getKpiDateParams(),
        dataType: 'json'
      }).done(function(res) {
        if (!res || res.status !== 'success' || !res.data) return;
        if (window.updateCircleWiseAttendedChart) {
          window.updateCircleWiseAttendedChart(res.data);
        }
      });
    }

    function loadP1p2CallsTrendChart() {
      return $.ajax({
        url: P1P2_CALLS_TREND_API,
        type: 'GET',
        data: getKpiDateParams(),
        dataType: 'json'
      }).done(function(res) {
        if (!res || res.status !== 'success' || !res.data) return;
        if (window.updateP1p2CallsTrendChart) {
          window.updateP1p2CallsTrendChart(res.data);
        }
      });
    }

    function loadDayWiseSummary() {
      return $.ajax({
        url: DAY_WISE_SUMMARY_API,
        type: 'GET',
        data: getKpiDateParams(),
        dataType: 'json'
      }).done(function(res) {
        if (!res || res.status !== 'success' || !res.data) return;
        renderDayWiseTable(res.data.rows || [], res.data.total || null);
      });
    }

    function loadComplianceWidgets() {
      loadComplianceTrendChart();
      loadCallEfficiencyChart();
      loadSlaPerformanceChart();
      loadCallConversionChart();
      loadCallAttendantInsightChart('snoc', 'callAttendantSnoc');
      loadCallAttendantInsightChart('cog', 'callAttendantCog');
      loadCallAttendantInsightChart('circle', 'callAttendantCircle');
      loadCircleWiseAttendantChart();
      loadP1p2CallsTrendChart();
      loadDayWiseSummary();
    }

    window.loadComplianceKpi = loadComplianceKpi;
    window.loadComplianceWidgets = loadComplianceWidgets;

    $(document).ready(function() {
      $(document).on('click', '.download-badge', function(e) {
        e.preventDefault();
        e.stopPropagation();
        downloadComplianceCsv($(this).data('export-type'));
      });

      loadRanPacoCounts();
      loadComplianceKpi();
      loadComplianceWidgets();
      setInterval(function() {
        loadRanPacoCounts();
        loadComplianceKpi();
        loadComplianceWidgets();
      }, REFRESH_MS);
    });
  })();
</script>

<!-- 2. Missing Dependencies -->

<script>

var filterTimer;

function reloadDashboard() {
    clearTimeout(filterTimer);

    filterTimer = setTimeout(function () {
        loadComplianceKpi();
        loadComplianceWidgets();
    }, 300);
}

  var defaultEndDate = new Date();
  var defaultStartDate = new Date();
  defaultStartDate.setDate(defaultStartDate.getDate() - 6);

  // window.startPicker = flatpickr("#startDate", {
  //   dateFormat: "d M Y",
  //   defaultDate: defaultStartDate,
  //   maxDate: defaultEndDate,
  //   clickOpens: true,
  //   onChange: function(selectedDates) {
  //     window.endPicker.set('minDate', selectedDates[0]);
  //     //if (window.loadComplianceKpi) window.loadComplianceKpi();
  //     //if (window.loadComplianceWidgets) window.loadComplianceWidgets();
  //   }
  // });

  window.startPicker = flatpickr("#startDate", {
    dateFormat: "d M Y",
    defaultDate: defaultStartDate,
    maxDate: defaultEndDate,
    clickOpens: true,

    onChange: function(selectedDates) {
        window.endPicker.set('minDate', selectedDates[0]);
        reloadDashboard();
    }
});


window.endPicker = flatpickr("#endDate", {
    dateFormat: "d M Y",
    defaultDate: defaultEndDate,
    minDate: defaultStartDate,
    clickOpens: true,

    onChange: function(selectedDates) {
        window.startPicker.set('maxDate', selectedDates[0]);
        reloadDashboard();
    }
});

  // window.endPicker = flatpickr("#endDate", {
  //   dateFormat: "d M Y",
  //   defaultDate: defaultEndDate,
  //   minDate: defaultStartDate,
  //   clickOpens: true,
  //   onChange: function(selectedDates) {
  //     window.startPicker.set('maxDate', selectedDates[0]);
  //     ///if (window.loadComplianceKpi) window.loadComplianceKpi();
  //     ///if (window.loadComplianceWidgets) window.loadComplianceWidgets();
  //   }
  // });

  ///if (window.loadComplianceKpi) window.loadComplianceKpi();
  ///if (window.loadComplianceWidgets) window.loadComplianceWidgets();

  // 🔥 Make full box clickable
  document.getElementById("startDateBox").addEventListener("click", function() {
    window.startPicker.open();
  });

  document.getElementById("endDateBox").addEventListener("click", function() {
    window.endPicker.open();
  });
</script>
<script>
  Chart.plugins.register(ChartDataLabels);

  const isDarkMode = () => document.body.classList.contains('dark');
  const getDynamicColor = () => isDarkMode() ? '#ffffff' : '#000000';
  const emptyLabels = [];
  window.complianceCharts = {};

  const legendMargin = {
    id: "legendMargin",
    beforeInit(chart) {
      const originalFit = chart.legend.fit;
      chart.legend.fit = function fit() {
        originalFit.bind(chart.legend)();
        this.height += 16;
      };
    },
  };

  window.complianceCharts.trend = new Chart(
    document.getElementById("Compliance-Non-Compliance"), {
      type: "line",

      plugins: [
        ChartDataLabels,
        legendMargin,
        {
          beforeDraw: function(chart) {
            const ctx = chart.chart.ctx;
            const legend = chart.legend;
            if (!legend) return;

            const padding = 8;

            ctx.save();
            ctx.fillStyle = isDarkMode() ? "#1f2937" : "#ffffff";
            ctx.strokeStyle = isDarkMode() ? "#374151" : "#e5e7eb";
            ctx.lineWidth = 1;

            ctx.fillRect(
              legend.left - padding,
              legend.top - padding,
              legend.width + padding * 2,
              legend.height + padding * 2
            );

            ctx.strokeRect(
              legend.left - padding,
              legend.top - padding,
              legend.width + padding * 2,
              legend.height + padding * 2
            );

            ctx.restore();
          }
        }
      ],

      data: {
        labels: emptyLabels,
        datasets: [{
            label: "% Calls Attempted (C/B)",
            data: [],
            borderColor: "#28a745",
            backgroundColor: "rgba(40,167,69,0.15)"
          },
          {
            label: "% Calls Attended (D/C)",
            data: [],
            borderColor: "#ff9800",
            backgroundColor: "rgba(255,152,0,0.15)"
          },
          {
            label: "TT SLA Compliance(%) (E/A)",
            data: [],
            borderColor: "#2196f3",
            backgroundColor: "rgba(33,150,243,0.15)"
          }
        ].map(ds => ({
          ...ds,
          fill: false,
          tension: 0.3,
          pointRadius: 4,
          pointBackgroundColor: ds.borderColor,
          pointBorderColor: "#fff",
          pointBorderWidth: 2,
          borderWidth: 2
        }))
      },

      options: {
        maintainAspectRatio: true,

        tooltips: {
          mode: "index",
          intersect: false,
          callbacks: {
            label: function(tooltipItem, data) {
              return (
                data.datasets[tooltipItem.datasetIndex].label +
                ": " +
                tooltipItem.yLabel +
                "%"
              );
            }
          }
        },

        hover: {
          mode: "nearest",
          intersect: true
        },

        legend: {
          position: "top",
          labels: {
            boxWidth: 40,
            boxHeight: 8,
            padding: 16,
            fontSize: 11,
            fontColor: getDynamicColor(),

            generateLabels: function(chart) {
              const datasets = chart.data.datasets;

              return datasets.map(function(ds, i) {
                return {
                  text: ds.label,
                  fillStyle: ds.borderColor,
                  strokeStyle: ds.borderColor,
                  lineWidth: 0,
                  hidden: !chart.isDatasetVisible(i),
                  index: i
                };
              });
            }
          }
        },

        layout: {
          padding: {
            top: 25
          }
        },

        plugins: {
          datalabels: {
            display: false // ← sab labels hide
          }
        },

        scales: {
          yAxes: [{
            ticks: {
              max: 110,
              stepSize: 25,
              callback: v => (v <= 100 ? v + "%" : ""),
              padding: 10,
              fontColor: getDynamicColor()
            },
            gridLines: {
              color: isDarkMode() ?
                "rgba(255,255,255,0.1)" : "rgba(0,0,0,0.1)"
            }
          }],

          xAxes: [{
            gridLines: {
              display: false
            },
            ticks: {
              padding: 8,
              fontColor: getDynamicColor()
            }
          }]
        }
      }
    }
  );

  const commonPlugins = {
    datalabels: {
      anchor: "center",
      align: "center",
      offset: 2,
      font: {
        size: 9,
        weight: "bold"
      },
      formatter: (val) => val,
      color: getDynamicColor
    },
    legend: {
      position: "center",
      labels: {
        usePointStyle: true,
        boxWidth: 6,
        font: {
          size: 11
        },
        color: getDynamicColor
      }
    },
  };

  window.complianceCharts.efficiency = new Chart(document.getElementById("callEfficiency"), {
    type: "bar",
    data: {
      labels: emptyLabels,
      datasets: [{
          label: "Received",
          data: [],
          backgroundColor: "#28a745",
          borderRadius: 4
        },
        {
          label: "Not Received",
          data: [],
          backgroundColor: "#ff9800",
          borderRadius: 4
        },
      ],
    },
    options: {
      maintainAspectRatio: true,
      plugins: commonPlugins,
      scales: {
        yAxes: [{
          stacked: true,
          ticks: {
            beginAtZero: true,
            min: 0,
            stepSize: 50,
            padding: 10,
            callback: function(value) {
              return value;
            },
            fontColor: getDynamicColor()
          },
          gridLines: {
            color: isDarkMode() ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)',
            drawBorder: false
          }
        }],
        xAxes: [{
          stacked: true,
          gridLines: {
            display: false
          },
          ticks: {
            padding: 10,
            fontColor: getDynamicColor()
          }
        }]
      }
    },
  });

  window.complianceCharts.sla = new Chart(document.getElementById("slaPerformance"), {
    type: "bar",
    data: {
      labels: emptyLabels,
      datasets: [{
          label: "Within SLA",
          data: [],
          backgroundColor: "#2ea44f",
          barThickness: 28,
          datalabels: {
            anchor: "center",
            align: "center",
            color: "#fff",
            font: {
              size: 11,
              weight: "bold"
            }
          }
        },
        {
          label: "Out of SLA",
          data: [],
          backgroundColor: "#e53935",
          barThickness: 28,
          datalabels: {
            anchor: "end",
            align: "top",
            color: "#e53935",
            font: {
              size: 11,
              weight: "bold"
            },
            formatter: v => v > 0 ? v : ""
          }
        }
      ]
    },
    options: {
      maintainAspectRatio: true,

      legend: {
        position: "top",
        labels: {
          usePointStyle: true,
          boxWidth: 10,
          fontSize: 12
        }
      },

      scales: {
        xAxes: [{
          stacked: true,
          gridLines: {
            display: false
          },
          ticks: {
            padding: 10,
            fontSize: 11
          }
        }],
        yAxes: [{
          stacked: true,
          ticks: {
            beginAtZero: true,
            stepSize: 50,
            padding: 15
          },
          gridLines: {
            color: "rgba(0,0,0,0.06)"
          }
        }]
      },

      plugins: {
        datalabels: {
          clamp: true
        }
      }
    }
  });

  var donutBucketLabels = [">90%", "80-90%", "70-80%", "<70%"];
  var donutBucketColors = ["#28a745", "#fd7e14", "#ffc107", "#dc3545"];

  function createAttendantDonutChart(canvasId, chartKey) {
    window.complianceCharts[chartKey] = new Chart(document.getElementById(canvasId), {
      type: "doughnut",
      data: {
        labels: donutBucketLabels,
        datasets: [{
          data: [0, 0, 0, 0],
          backgroundColor: donutBucketColors,
          borderWidth: 0,
          hoverOffset: 6
        }]
      },
      options: {
        maintainAspectRatio: false,
        cutout: '68%',
        plugins: {
          legend: {
            display: true,
            position: "bottom",
            labels: {
              boxWidth: 12,
              padding: 15,
              fontSize: 11
            }
          },
          datalabels: {
            color: "#fff",
            font: {
              weight: "bold",
              size: 11
            },
            formatter: function(v, ctx) {
              var data = ctx.chart.data.datasets[0].data || [];
              var sum = data.reduce(function(a, b) {
                return a + b;
              }, 0);
              return sum > 0 ? ((v / sum) * 100).toFixed(1) + "%" : "";
            }
          }
        },
      },
    });
  }

  createAttendantDonutChart("callRatio", "callRatio");
  createAttendantDonutChart("callAttendant", "callAttendantSnoc");
  createAttendantDonutChart("callAttendant1", "callAttendantCog");
  createAttendantDonutChart("callAttendant2", "callAttendantCircle");

  window.complianceCharts.circleWiseAttended = new Chart(
    document.getElementById("circleWiseAttended"), {
      type: "bar",

      data: {
        labels: [],
        datasets: [{
          label: "Call Attended %",
          data: [],

          backgroundColor: function(context) {
            var value = context.dataset.data[context.dataIndex];

            if (value > 90) return "#28a745"; // Green
            if (value >= 80) return "#fd7e14"; // Orange
            if (value >= 70) return "#ffc107"; // Amber

            return "#dc3545"; // Red
          },

          borderRadius: 6,
          barThickness: 16
        }]
      },

      options: {
        maintainAspectRatio: false,

        legend: {
          display: false
        },
        layout: {
          padding: {
            top: 35
          }
        },
        plugins: {
          datalabels: {
            anchor: "end",
            align: "top",
            color: getDynamicColor(),
            font: {
              weight: "bold",
              size: 10
            },
            formatter: function(v) {
              return v + "%";
            }
          }
        },

        scales: {
          yAxes: [{
            ticks: {
              beginAtZero: true,
              max: 100,
              stepSize: 20,
              callback: function(v) {
                return v + "%";
              }
            }
          }],

          xAxes: [{
            gridLines: {
              display: false
            },
            ticks: {
              autoSkip: false,
              maxRotation: 90,
              minRotation: 90,
              fontSize: 10
            }
          }]
        }
      }
    }
  );

  // end of nimesh 9 june 
  // nimesh 9 june
  window.updateComplianceTrendChart = function(data) {
    console.log('TREND DATA', data);
    var chart = window.complianceCharts.trend;
    if (!chart || !data) return;

    chart.data.labels = data.labels || [];
    chart.data.datasets[0].data = data.cb || [];
    chart.data.datasets[1].data = data.dc || [];
    chart.data.datasets[2].data = data.ea || [];
    chart.update();
  };

  window.updateAttendantInsightChart = function(chartKey, data) {
    console.log(chartKey, data.values);
    var chart = window.complianceCharts[chartKey];
    if (!chart || !data) return;

    chart.data.labels = data.labels || donutBucketLabels;
    chart.data.datasets[0].data = data.values || [0, 0, 0, 0];
    chart.update();
  };

  window.updateCallEfficiencyChart = function(data) {
    var chart = window.complianceCharts.efficiency;
    if (!chart || !data) return;
    chart.data.labels = data.labels || [];
    chart.data.datasets[0].data = data.received || [];
    chart.data.datasets[1].data = data.notReceived || [];
    chart.update();
  };

  window.updateSlaPerformanceChart = function(data) {
    var chart = window.complianceCharts.sla;
    if (!chart || !data) return;
    chart.data.labels = data.labels || [];
    chart.data.datasets[0].data = data.withinSla || [];
    chart.data.datasets[1].data = data.outOfSla || [];
    chart.update();
  };
  // nimesh 9 june
  // window.updateCallConversionChart = function(data) {
  //   var chart = window.complianceCharts.ratio;
  //   if (!chart || !data) return;
  //   chart.data.datasets[0].data = [data.received || 0, data.notReceived || 0];
  //   chart.update();
  // };

  // end of nimesh 9 june

  // window.updateP1p2CallsTrendChart = function(data) {
  //   var chart = window.complianceCharts.p1p2Trend;
  //   if (!chart || !data) return;
  //   var tt = data.p1p2_tt || [];
  //   var attempted = data.callsAttempted || [];
  //   chart.data.labels = data.labels || [];
  //   chart.data.datasets[0].data = tt;
  //   chart.data.datasets[1].data = attempted;
  //   var maxTt = Math.max.apply(null, tt.concat([0]));
  //   var maxCalls = Math.max.apply(null, attempted.concat([0]));
  //   chart.options.scales.yAxes[0].ticks.max = Math.max(80, Math.ceil(maxTt / 20) * 20);
  //   chart.options.scales.yAxes[1].ticks.max = Math.max(250, Math.ceil(maxCalls / 50) * 50);
  //   chart.update();
  // };


  // nimesh 9 june
  window.updateCircleWiseAttendedChart = function(data) {
    var chart = window.complianceCharts.circleWiseAttended;
    if (!chart || !data) return;

    chart.data.labels = data.labels || [];
    chart.data.datasets[0].data = data.values || [];
    chart.update();
  };

  window.updateAllCharts = function() {
    Object.keys(window.complianceCharts).forEach(function(key) {
      var chart = window.complianceCharts[key];
      if (chart) chart.update();
    });
  };

  if (localStorage.getItem("theme") === "dark") {
    document.body.classList.add("dark");
    if (typeof themeToggle !== 'undefined') {
      themeToggle.innerHTML = '<i class="fas fa-sun"></i>';
    }
    setTimeout(function() {
      window.updateAllCharts();
    }, 300);
  }

  if (window.loadComplianceWidgets) window.loadComplianceWidgets();
</script>

@endsection
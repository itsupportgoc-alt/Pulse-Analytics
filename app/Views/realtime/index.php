<?php use App\Analytics\DateRange; ?>
<?php $range = DateRange::fromRequest($_GET); ?>
<?php \App\Core\View::partial('filters', ['range' => $range, 'siteId' => $siteId, 'showRange' => false, 'sites' => $sites]); ?>

<div id="realtimeRoot" data-site="<?= e((string) $siteId) ?>">
    <div class="kpi-grid">
        <div class="kpi-card live">
            <div class="kpi-top">
                <span class="kpi-label">Active visitors</span>
                <span class="kpi-icon"><i class="fa-solid fa-signal"></i></span>
            </div>
            <div class="kpi-value" id="rtActive">—</div>
            <div class="kpi-foot"><span id="rtStatus" class="badge success"><span class="dot"></span> Connecting</span></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Monitoring window</span><span class="kpi-icon"><i class="fa-regular fa-clock"></i></span></div>
            <div class="kpi-value" style="font-size:18px" id="rtWindow">—</div>
            <div class="kpi-foot">auto-refreshes every 5 seconds</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Last refresh</span><span class="kpi-icon"><i class="fa-solid fa-rotate"></i></span></div>
            <div class="kpi-value" style="font-size:18px" id="rtUpdated">Waiting…</div>
            <div class="kpi-foot">no full page reload required</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Controls</span><span class="kpi-icon"><i class="fa-solid fa-sliders"></i></span></div>
            <div class="kpi-value" style="font-size:18px;margin-top:4px">
                <button class="btn btn-outline-secondary btn-sm" id="rtPause" type="button"><i class="fa-solid fa-pause"></i> Pause</button>
            </div>
            <div class="kpi-foot">pause to inspect a snapshot</div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="panel">
                <div class="panel-head">
                    <h2>Visitors online now</h2>
                    <span class="panel-sub">Only visitors who generated tracking events appear here</span>
                </div>
                <div class="table-wrap">
                    <table class="table-modern">
                        <thead>
                            <tr>
                                <th>Website</th>
                                <th>Current page</th>
                                <th>Device</th>
                                <th>Country</th>
                                <th>Browser / OS</th>
                                <th class="num">Pages</th>
                                <th class="num">Session</th>
                                <th>Last activity</th>
                            </tr>
                        </thead>
                        <tbody id="rtRows">
                            <tr><td colspan="8"><div class="table-empty"><i class="fa-solid fa-spinner fa-spin"></i>Loading live sessions…</div></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="panel">
                <div class="panel-head"><h2>Active by website</h2></div>
                <div class="panel-body" id="rtSites"><div class="text-muted small">Loading…</div></div>
            </div>
            <div class="panel">
                <div class="panel-head"><h2>Current pages</h2></div>
                <div class="panel-body" id="rtPages"><div class="text-muted small">Loading…</div></div>
            </div>
            <div class="panel">
                <div class="panel-head"><h2>Locations</h2></div>
                <div class="panel-body" id="rtCountries"><div class="text-muted small">Loading…</div></div>
            </div>
            <div class="panel">
                <div class="panel-head"><h2>About this view</h2></div>
                <div class="panel-body small text-muted">
                    <p class="mb-2">A visitor stays "online" while sessions keep receiving page views or heartbeats.</p>
                    <p class="mb-0">Sessions expire after 30 minutes of inactivity. Counts exclude bots and any request that fails origin validation.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php use App\Core\Csrf; ?>
<?php if (!$site): ?>
    <div class="panel">
        <div class="panel-body text-center py-5">
            <div class="table-empty"><i class="fa-solid fa-globe"></i>Add a website first to generate its tracking snippet.</div>
            <a class="btn btn-primary" href="<?= e(url('websites.php?new=1')) ?>"><i class="fa-solid fa-plus"></i> Add website</a>
        </div>
    </div>
<?php return; endif; ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="panel">
            <div class="panel-head">
                <h2>Tracking snippet — <?= e($site['name']) ?></h2>
                <div class="panel-actions">
                    <?php if (!empty($site['tracking_verified_at'])): ?>
                        <span class="badge success"><i class="fa-solid fa-check"></i> Verified <?= e(time_ago($site['tracking_verified_at'])) ?></span>
                    <?php else: ?>
                        <span class="badge warning"><i class="fa-solid fa-hourglass-half"></i> Not received yet</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="panel-body">
                <p class="text-muted small mb-2">Paste this just before <code>&lt;/head&gt;</code> on every page of <strong><?= e($site['domain']) ?></strong>. It is async, deferred and about 9&nbsp;KB.</p>
                <div class="code-block mb-4" id="snippetBox"><?= e($snippet) ?>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" data-copy="<?= e($snippet) ?>"><i class="fa-regular fa-copy"></i> Copy</button>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="panel" style="margin:0">
                            <div class="panel-body py-3">
                                <div class="kpi-label mb-1">Tracking ID</div>
                                <div class="d-flex align-items-center gap-2">
                                    <code class="path"><?= e($site['tracking_id']) ?></code>
                                    <button class="btn btn-sm btn-outline-secondary btn-icon" data-copy="<?= e($site['tracking_id']) ?>"><i class="fa-regular fa-copy"></i></button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="panel" style="margin:0">
                            <div class="panel-body py-3">
                                <div class="kpi-label mb-1">Last data received</div>
                                <div class="d-flex align-items-center gap-2">
                                    <strong><?= e($site['last_event_at'] ? time_ago($site['last_event_at']) : 'Never') ?></strong>
                                    <?php if ($site['last_event_at']): ?><span class="badge success">live</span><?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <h3 class="section-title">Consent-first variant</h3>
                <p class="text-muted small">Use this when your site shows a cookie banner. No identifiers are stored until you call <code>window.pulseSetConsent(true)</code>; set <code>window.pulseConsentCallback</code> to receive the callback.</p>
                <div class="code-block mb-4"><?= e($consentSnippet) ?>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" data-copy="<?= e($consentSnippet) ?>"><i class="fa-regular fa-copy"></i> Copy</button>
                </div>

                <h3 class="section-title">Custom events &amp; conversions</h3>
                <div class="code-block"><?= e($eventSnippet) ?>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" data-copy="<?= e($eventSnippet) ?>"><i class="fa-regular fa-copy"></i> Copy</button>
                </div>
                <p class="text-muted small mt-2">Outbound links and downloads are captured automatically. Disable them with <code>data-track-outbound="false"</code> or <code>data-track-downloads="false"</code>.</p>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h2>Verify the installation</h2></div>
            <div class="panel-body">
                <ol class="small text-muted ps-3 mb-3">
                    <li>Add the snippet to the site and open any page.</li>
                    <li>Reload this page — "Last data received" should update within seconds.</li>
                    <li>Open <a href="<?= e(url('realtime.php')) ?>">Real-Time Visitors</a> to watch the visit arrive.</li>
                </ol>
                <p class="small text-muted">Server-side test (replace the URL with a page on <?= e($site['domain']) ?>):</p>
                <div class="code-block"><?= e($testCommand) ?>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" data-copy="<?= e($testCommand) ?>"><i class="fa-regular fa-copy"></i> Copy</button>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="panel">
            <div class="panel-head"><h2>Installation checklist</h2></div>
            <div class="panel-body small">
                <?php
                $checks = [
                    [(int) $site['tracking_enabled'] === 1, 'Tracking enabled for this website'],
                    [in_array($site['status'], ['active'], true), 'Website status is active'],
                    [normalize_domain($site['url']) === $site['domain'], 'URL and domain match exactly'],
                    [!empty($site['tracking_verified_at']), 'First tracking event received'],
                    [(bool) preg_match('#^https://#', $base), 'Tracker served over HTTPS'],
                ];
                foreach ($checks as [$ok, $label]): ?>
                    <div class="d-flex gap-2 align-items-start mb-2">
                        <i class="fa-solid <?= $ok ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" style="color: <?= $ok ? 'var(--success)' : 'var(--warning)' ?>; margin-top:2px"></i>
                        <span><?= e($label) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h2>Websites</h2></div>
            <div class="panel-body flush">
                <div class="table-wrap">
                    <table class="table-modern">
                        <tbody>
                        <?php foreach ($sites as $item): ?>
                            <tr>
                                <td>
                                    <a href="<?= e(url('install-tracking.php?site=' . (int) $item['id'])) ?>"><?= e($item['name']) ?></a>
                                    <div class="tiny text-muted"><?= e($item['domain']) ?></div>
                                </td>
                                <td class="text-end">
                                    <?php if (!empty($item['tracking_verified_at'])): ?>
                                        <span class="badge success">Active</span>
                                    <?php else: ?>
                                        <span class="badge warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h2>Privacy defaults</h2></div>
            <div class="panel-body small text-muted">
                <p class="mb-2"><i class="fa-solid fa-shield-halved me-1"></i> IP addresses are stored only as salted hashes<?= \App\Core\Settings::bool('anonymize_ip') ? ' of anonymised IPs' : '' ?>.</p>
                <p class="mb-2"><i class="fa-solid fa-cookie-bite me-1"></i> Consent mode: <strong><?= e(\App\Core\Settings::get('consent_mode')) ?></strong>.</p>
                <p class="mb-0"><i class="fa-solid fa-user-secret me-1"></i> No keystroke capture, no session recording, no fingerprinting.</p>
            </div>
        </div>
    </div>
</div>

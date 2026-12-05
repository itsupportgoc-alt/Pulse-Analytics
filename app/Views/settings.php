<?php
use App\Core\Csrf;
use App\Core\Settings;
use App\Core\Auth;
?>
<div class="row g-4">
    <div class="col-xl-6">
        <div class="panel" id="general">
            <div class="panel-head"><h2>General</h2></div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('settings.php')) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="save_general">
                    <div class="mb-3">
                        <label class="form-label" for="app_name">Application name</label>
                        <input class="form-control" id="app_name" name="app_name" required maxlength="60" value="<?= e(Settings::get('app_name')) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="app_timezone">Timezone</label>
                        <select class="form-select" id="app_timezone" name="app_timezone">
                            <?php foreach ($timezones as $tz): ?>
                                <option value="<?= e($tz) ?>" <?= Settings::get('app_timezone') === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Used for all reports and stored event timestamps.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="tracking_base_url">Tracking base URL</label>
                        <input class="form-control" id="tracking_base_url" name="tracking_base_url" value="<?= e(Settings::get('tracking_base_url')) ?>" placeholder="<?= e(app_url('')) ?>">
                        <div class="form-text">Public HTTPS URL of this dashboard used in generated snippets. Leave empty to auto-detect.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="privacy_notice_url">Privacy notice URL</label>
                        <input class="form-control" id="privacy_notice_url" name="privacy_notice_url" value="<?= e(Settings::get('privacy_notice_url')) ?>" placeholder="https://example.com/privacy">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="privacy_contact_email">Privacy contact email</label>
                        <input class="form-control" id="privacy_contact_email" name="privacy_contact_email" type="email" value="<?= e(Settings::get('privacy_contact_email')) ?>" placeholder="privacy@example.com">
                    </div>
                    <button class="btn btn-primary" type="submit">Save general settings</button>
                </form>
            </div>
        </div>

        <div class="panel" id="privacy">
            <div class="panel-head"><h2>Privacy &amp; data retention</h2></div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('settings.php')) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="save_privacy">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="anonymize_ip" name="anonymize_ip" <?= Settings::bool('anonymize_ip') ? 'checked' : '' ?>>
                        <label class="form-check-label" for="anonymize_ip">Anonymise IP addresses before hashing (recommended)</label>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="respect_dnt" name="respect_dnt" <?= Settings::bool('respect_dnt') ? 'checked' : '' ?>>
                        <label class="form-check-label" for="respect_dnt">Respect the browser Do-Not-Track signal</label>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="track_bots" name="track_bots" <?= Settings::bool('track_bots') ? 'checked' : '' ?>>
                        <label class="form-check-label" for="track_bots">Store bot / crawler traffic (excluded by default)</label>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="geo_enabled" name="geo_enabled" <?= Settings::bool('geo_enabled') ? 'checked' : '' ?>>
                        <label class="form-check-label" for="geo_enabled">Look up visitor country (country/region/city only, cached)</label>
                    </div>
                    <div class="row g-3 mt-1">
                        <div class="col-sm-6">
                            <label class="form-label" for="consent_mode">Consent mode</label>
                            <select class="form-select" id="consent_mode" name="consent_mode">
                                <option value="inherit" <?= Settings::get('consent_mode') === 'inherit' ? 'selected' : '' ?>>Inherit (store identifiers immediately)</option>
                                <option value="required" <?= Settings::get('consent_mode') === 'required' ? 'selected' : '' ?>>Required (wait for consent)</option>
                            </select>
                        </div>
                        <div class="col-sm-3">
                            <label class="form-label" for="session_timeout">Session timeout (s)</label>
                            <input class="form-control" type="number" min="300" max="7200" id="session_timeout" name="session_timeout" value="<?= (int) Settings::int('session_timeout') ?>">
                        </div>
                        <div class="col-sm-3">
                            <label class="form-label" for="active_window">Active window (s)</label>
                            <input class="form-control" type="number" min="60" max="3600" id="active_window" name="active_window" value="<?= (int) Settings::int('active_window') ?>">
                        </div>
                    </div>
                    <h3 class="section-title mt-4">Retention (days)</h3>
                    <div class="row g-3">
                        <?php foreach ([
                            'events_days' => 'Tracking events', 'pageviews_days' => 'Page views',
                            'sessions_days' => 'Sessions & conversions', 'visitors_days' => 'Visitors',
                            'alerts_days' => 'Resolved alerts', 'audit_days' => 'Audit logs',
                        ] as $key => $label): ?>
                            <div class="col-sm-4">
                                <label class="form-label" for="retention_<?= e($key) ?>"><?= e($label) ?></label>
                                <input class="form-control" type="number" min="7" max="3650" id="retention_<?= e($key) ?>" name="retention_<?= e($key) ?>" value="<?= (int) Settings::int('retention_' . $key) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="form-text mt-3">Retention is enforced by <code>cron/maintenance.php</code>. You can also purge data manually below.</p>
                    <button class="btn btn-primary" type="submit">Save privacy settings</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-6">
        <div class="panel" id="monitoring">
            <div class="panel-head"><h2>Monitoring &amp; alerts</h2></div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('settings.php')) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="save_monitoring">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="uptime_enabled" name="uptime_enabled" <?= Settings::bool('uptime_enabled') ? 'checked' : '' ?>>
                        <label class="form-check-label" for="uptime_enabled">Enable scheduled uptime checks</label>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="email_alerts_enabled" name="email_alerts_enabled" <?= Settings::bool('email_alerts_enabled') ? 'checked' : '' ?>>
                        <label class="form-check-label" for="email_alerts_enabled">Email new critical alerts (requires mail configuration)</label>
                    </div>
                    <div class="row g-3">
                        <div class="col-sm-4">
                            <label class="form-label" for="uptime_timeout">Timeout (s)</label>
                            <input class="form-control" type="number" min="3" max="60" id="uptime_timeout" name="uptime_timeout" value="<?= (int) Settings::int('uptime_timeout') ?>">
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label" for="slow_threshold_ms">Slow (ms)</label>
                            <input class="form-control" type="number" min="500" max="60000" step="100" id="slow_threshold_ms" name="slow_threshold_ms" value="<?= (int) Settings::int('slow_threshold_ms') ?>">
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label" for="ssl_warn_days">SSL warning (days)</label>
                            <input class="form-control" type="number" min="1" max="120" id="ssl_warn_days" name="ssl_warn_days" value="<?= (int) Settings::int('ssl_warn_days') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="alert_email">Fallback alert email</label>
                            <input class="form-control" type="email" id="alert_email" name="alert_email" value="<?= e(Settings::get('alert_email')) ?>" placeholder="ops@example.com">
                        </div>
                    </div>
                    <button class="btn btn-primary mt-3" type="submit">Save monitoring settings</button>
                </form>
            </div>
        </div>

        <div class="panel" id="account">
            <div class="panel-head"><h2>My account</h2></div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('settings.php')) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="save_account">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="account_name">Name</label>
                            <input class="form-control" id="account_name" name="name" required maxlength="100" value="<?= e($currentUser['name']) ?>">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="account_email">Email</label>
                            <input class="form-control" type="email" id="account_email" name="email" required maxlength="190" value="<?= e($currentUser['email']) ?>">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="current_password">Current password</label>
                            <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password">
                            <div class="form-text">Only needed when changing the password.</div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="new_password">New password</label>
                            <input class="form-control" type="password" id="new_password" name="new_password" minlength="10" autocomplete="new-password">
                        </div>
                    </div>
                    <button class="btn btn-primary mt-3" type="submit">Update account</button>
                    <div class="small text-muted mt-3">Last login: <?= e($currentUser['last_login_at'] ? format_datetime($currentUser['last_login_at']) : '—') ?></div>
                </form>
            </div>
        </div>

        <div class="panel" id="admins">
            <div class="panel-head"><h2>Administrators</h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last login</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($admins as $admin): ?>
                        <tr>
                            <td><strong><?= e($admin['name']) ?></strong><div class="tiny text-muted"><?= e($admin['email']) ?></div></td>
                            <td><span class="badge <?= $admin['role'] === 'admin' ? 'primary' : 'secondary' ?>"><?= e(ucfirst($admin['role'])) ?></span></td>
                            <td><span class="badge <?= (int) $admin['is_active'] ? 'success' : 'secondary' ?>"><?= (int) $admin['is_active'] ? 'Active' : 'Disabled' ?></span></td>
                            <td class="small text-muted"><?= e($admin['last_login_at'] ? time_ago($admin['last_login_at']) : 'never') ?></td>
                            <td class="text-end">
                                <?php if ((int) $admin['id'] !== (int) $currentUser['id'] && Auth::isAdmin()): ?>
                                    <form method="post" class="m-0">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="toggle_admin">
                                        <input type="hidden" name="id" value="<?= (int) $admin['id'] ?>">
                                        <button class="btn btn-outline-secondary btn-sm"><?= (int) $admin['is_active'] ? 'Disable' : 'Enable' ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (Auth::isAdmin()): ?>
            <div class="panel-body border-top">
                <form method="post" action="<?= e(url('settings.php')) ?>" class="row g-2 align-items-end">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="add_admin">
                    <div class="col-sm-3"><label class="form-label" for="new_admin_name">Name</label><input class="form-control" id="new_admin_name" name="name" required></div>
                    <div class="col-sm-4"><label class="form-label" for="new_admin_email">Email</label><input class="form-control" type="email" id="new_admin_email" name="email" required></div>
                    <div class="col-sm-3"><label class="form-label" for="new_admin_password">Password</label><input class="form-control" type="password" id="new_admin_password" name="password" minlength="10" required></div>
                    <div class="col-sm-2">
                        <label class="form-label" for="new_admin_role">Role</label>
                        <select class="form-select" id="new_admin_role" name="role"><option value="admin">Admin</option><option value="viewer">Viewer</option></select>
                    </div>
                    <div class="col-12"><button class="btn btn-outline-secondary btn-sm" type="submit"><i class="fa-solid fa-user-plus"></i> Add account</button></div>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <?php if (Auth::isAdmin()): ?>
        <div class="panel" id="danger">
            <div class="panel-head"><h2>Data deletion</h2></div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('settings.php')) ?>" class="mb-4">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="purge_site">
                    <label class="form-label" for="purge_website">Delete all analytics for a website</label>
                    <div class="d-flex gap-2">
                        <select class="form-select" name="website_id" id="purge_website" required>
                            <option value="">Select website…</option>
                            <?php foreach ($sites as $site): ?><option value="<?= (int) $site['id'] ?>"><?= e($site['name']) ?></option><?php endforeach; ?>
                        </select>
                        <button class="btn btn-danger text-nowrap" data-confirm="Delete ALL analytics data for this website? The website and tracking id stay, but all visitors, sessions, page views and events are permanently removed.">Delete data</button>
                    </div>
                    <div class="form-text">Keeps the website registration and tracking snippet. Uptime and alerts are reset too.</div>
                </form>
                <form method="post" action="<?= e(url('settings.php')) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="purge_older">
                    <label class="form-label" for="older_than_days">Delete analytics older than (days)</label>
                    <div class="d-flex gap-2">
                        <input class="form-control" type="number" id="older_than_days" name="older_than_days" min="1" max="3650" value="180" style="max-width:150px">
                        <button class="btn btn-outline-secondary text-nowrap" data-confirm="Permanently delete events, page views and sessions older than this?">Purge old data</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

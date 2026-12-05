<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Analytics\Stats;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Filters;
use App\Core\View;

Auth::requireLogin();

$goalTypes = ['custom_event', 'pageview', 'download', 'outbound', 'session_duration', 'pages_per_session'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'create') {
        $websiteId = (int) ($_POST['website_id'] ?? 0);
        $site = Database::one('SELECT * FROM websites WHERE id = ?', [$websiteId]);
        $name = trim((string) ($_POST['name'] ?? ''));
        $goalType = (string) ($_POST['goal_type'] ?? '');
        $matchValue = trim((string) ($_POST['match_value'] ?? ''));
        if (!$site || $name === '' || !in_array($goalType, $goalTypes, true)) {
            flash('danger', 'Choose a website, a name and a valid goal type.');
        } elseif ($matchValue === '' && !in_array($goalType, ['session_duration', 'pages_per_session'], true)) {
            flash('danger', 'This goal type needs a match value.');
        } elseif (in_array($goalType, ['session_duration', 'pages_per_session'], true) && (int) $matchValue < 1) {
            flash('danger', 'Enter a positive number for this goal.');
        } else {
            $id = Database::insert('analytics_goals', [
                'website_id'  => $websiteId,
                'name'        => mb_substr($name, 0, 120),
                'goal_type'   => $goalType,
                'match_value' => mb_substr($matchValue, 0, 190),
                'is_active'   => 1,
                'created_at'  => now(),
            ]);
            Audit::log('goal_created', 'goal', (string) $id, 'Created goal ' . $name . ' for ' . $site['name']);
            flash('success', 'Goal created. Conversions will be recorded from now on.');
        }
        redirect_to('conversions.php');
    }
    if ($action === 'toggle' || $action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $goal = Database::one('SELECT * FROM analytics_goals WHERE id = ?', [$id]);
        if ($goal) {
            if ($action === 'delete') {
                Database::delete('analytics_goals', 'id = ?', [$id]);
                Audit::log('goal_deleted', 'goal', (string) $id, 'Deleted goal ' . $goal['name']);
                flash('success', 'Goal deleted.');
            } else {
                $active = (int) !(int) $goal['is_active'];
                Database::update('analytics_goals', ['is_active' => $active], 'id = ?', [$id]);
                Audit::log('goal_toggled', 'goal', (string) $id, ($active ? 'Enabled' : 'Disabled') . ' goal ' . $goal['name']);
                flash('success', 'Goal ' . ($active ? 'enabled' : 'disabled') . '.');
            }
        }
        redirect_to('conversions.php');
    }
}

$range = Filters::range();
$scopeIds = Filters::scopeIds();
$goals = Stats::conversionStats($scopeIds, $range);
$sites = Database::all('SELECT id, name FROM websites ORDER BY name');

$recentSql = 'SELECT c.*, g.name AS goal_name, g.goal_type, w.name AS website_name, s.entry_path, s.country
              FROM conversions c
              JOIN analytics_goals g ON g.id = c.goal_id
              JOIN websites w ON w.id = c.website_id
              LEFT JOIN sessions s ON s.id = c.session_id
              WHERE c.created_at >= ? AND c.created_at < ?';
$recentParams = [$range->start(), $range->endExclusive()];
if ($scopeIds !== null) {
    $recentSql .= ' AND c.website_id IN (' . implode(',', array_map('intval', $scopeIds)) . ')';
}
$recentSql .= ' ORDER BY c.created_at DESC LIMIT 25';
$recent = Database::all($recentSql, $recentParams);

View::render('conversions', [
    'active'    => 'conversions',
    'pageTitle' => 'Conversions & Goals',
    'pageSubtitle' => 'Track signups, downloads, outbound clicks and engagement goals',
    'range'     => $range,
    'goals'     => $goals,
    'sites'     => $sites,
    'recent'    => $recent,
    'kpis'      => Stats::kpis($scopeIds, $range),
    'goalTypes' => $goalTypes,
], 'app');

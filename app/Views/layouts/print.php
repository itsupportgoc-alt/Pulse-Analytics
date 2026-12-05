<?php
$appName = \App\Core\Settings::get('app_name', 'Pulse Analytics');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= e($pageTitle ?? 'Report') ?> · <?= e($appName) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Arial, sans-serif; color: #111; margin: 32px; font-size: 12px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 14px; margin: 24px 0 8px; }
        .muted { color: #666; }
        .kpis { display: flex; flex-wrap: wrap; gap: 12px; margin: 16px 0; }
        .kpi { border: 1px solid #ddd; border-radius: 6px; padding: 10px 14px; min-width: 130px; }
        .kpi .label { font-size: 10px; text-transform: uppercase; color: #666; letter-spacing: .04em; }
        .kpi .value { font-size: 18px; font-weight: 700; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border-bottom: 1px solid #e5e5e5; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f5f5f5; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; }
        tbody tr:nth-child(even) { background: #fafafa; }
        .print-bar { position: fixed; top: 12px; right: 12px; }
        .print-bar button { padding: 8px 14px; border: 1px solid #333; background: #111; color: #fff; border-radius: 6px; cursor: pointer; }
        @media print { .print-bar { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="print-bar"><button onclick="window.print()">Print / Save as PDF</button></div>
    <?= $content ?>
</body>
</html>

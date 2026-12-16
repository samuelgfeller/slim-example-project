<?php

/**
 * @var \Slim\Views\PhpRenderer $this
 * @var int $authenticatedUserId
 * @var \App\Module\Dashboard\DisplayPage\Data\DashboardData[] $dashboards
 * @var array $enabledDashboards dashboard ids of enabled dashboards
 */

$this->setLayout('layout/layout.html.php');
$this->addAttribute('css', [
    'assets/client/read/client-read.css',
    'assets/general/page-component/skeleton-loader/skeleton-loader.css',
    'assets/client/read/client-read-note-skeleton-loader.css',
    'assets/client/list/client-list-skeleton-loader.css',
    'assets/client/list/client-list.css', // For clients
    'assets/general/page-component/contenteditable/contenteditable.css', // For notes
    'assets/general/page-component/loader/animated-checkmark.css', // Note loader
    'assets/client/note/client-note.css', // Note css
    'assets/general/page-component/filter-chip/filter-chip.css', // User
    'assets/user/list/user-list-skeleton-loader.css', // User
    'assets/user/list/user-list.css', // User
    'assets/general/page-component/panel/panel.css',
    'assets/dashboard/dashboard.css',
]);
$this->addAttribute('jsModules', [
    'assets/dashboard/dashboard-main.js',
]);
?>
<script id="page-translations" type="application/json">
    <?= addTranslationsArray([
        'No notes were found',
    ]) ?>
</script>

<h1><?= __('Dashboard') ?></h1>
<div id="dashboard-panel-toggle-buttons-div">
    <?php
    foreach ($dashboards as $dashboard) {
        $checked = in_array($dashboard->panelId, $enabledDashboards, true) ? 'checked' : '';
        echo '<label class="checkbox-label dashboard-panel-toggle-btn" data-panel-id="' . html($dashboard->panelId) . '">
                <input type="checkbox" ' . $checked . '><span>' .
            /* The html panel title is hardcoded html from the server and needs to be interpreted */
            $dashboard->title . '</span>
              </label>';
    }
    ?>
</div>
<div class="dashboard-panel-container">
    <?php
    foreach ($dashboards as $dashboard) { ?>
        <div class="panel-container <?= html($dashboard->panelClass) ?>" id="<?= html($dashboard->panelId) ?>">
            <div class="panel-header">
                <h2><?= /* The html panel title is hardcoded html from the server and needs to be interpreted */
                    $dashboard->title ?></h2>
                <img class="toggle-panel-icon" src="assets/general/general-img/action/arrow-icon.svg"
                     alt="toggle-open-close">
            </div>
            <div class="panel-content">
                <?= // The html panel content is hardcoded html from the server and needs to be interpreted
                $dashboard->panelHtmlContent ?>
            </div>
        </div>
        <?php
    } ?>
</div>

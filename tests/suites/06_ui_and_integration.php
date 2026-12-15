<?php
/**
 * Suite 06: Unraid UI, Overlay Editor, Hooks & Dynamix Integration
 */

// ----------------------------------------------------
suite('Unraid System & Docker Integration');
// ----------------------------------------------------
test('findHomepageContainer() detects container from templates or preferred name', function() {
    $found = findHomepageContainer('sonarr');
    assertEqual($found, 'sonarr', 'Finds existing template');

    $fallback = findHomepageContainer('non-existent-homepage-container-12345');
    assertTrue(!empty($fallback), 'Returns a valid fallback name');
    return true;
});

test('validateDockerSocket() detects Docker Socket Proxy configuration', function() {
    $socketCheck = validateDockerSocket('sonarr');
    assertTrue(isset($socketCheck['socketMounted']), 'socketMounted key exists');
    assertTrue(isset($socketCheck['connectionType']), 'connectionType key exists');
    return true;
});

test('Hook and Event files exist and are valid scripts', function() {
    $hookFile = dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/HomepageLabelsHook.page';
    $eventFile = dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/event/docker_container_created';

    assertTrue(file_exists($hookFile), 'HomepageLabelsHook.page exists');
    assertTrue(file_exists($eventFile), 'docker_container_created event file exists');

    $hookContent = file_get_contents($hookFile);
    assertTrue(strpos($hookContent, 'Menu="Buttons:99"') !== false, 'Hook uses Buttons:99 menu');
    assertTrue(strpos($hookContent, 'Disabled:Label') !== false, 'Hook contains Disabled:Label logic');
    assertTrue(strpos($hookContent, 'Add Homepage Labels') !== false, 'Hook renders Add Homepage Labels bottom link');
    assertTrue(strpos($hookContent, 'Edit Homepage Labels') !== false, 'Hook renders dynamic Edit Homepage Labels when labels exist');
    assertTrue(strpos($hookContent, 'Add another Path, Port, Variable, Label or Device') !== false, 'Hook anchors directly below Unraid Add Config link');
    assertTrue(strpos($hookContent, 'hpOpenOverlayEditor') !== false, 'Hook contains in-page Overlay Editor modal handler');
    assertTrue(strpos($hookContent, 'hpResolveContainerName') !== false, 'Hook resolves container name from xmlTemplate param and inputs');
    assertTrue(strpos($hookContent, 'hpNativeSyncFormLabels') !== false, 'Hook syncs saved overlay labels back to Unraid form DOM');

    $eventContent = file_get_contents($eventFile);
    assertTrue(strpos($eventContent, '#!/bin/bash') === 0, 'Event script is bash');
    assertTrue(strpos($eventContent, 'notify') !== false, 'Event script calls notify');
    return true;
});

test('Unified Tabbed Navigation (Option 2) hides duplicate Settings icon and supports tab routing', function() {
    $mainPage = file_get_contents(dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/HomepageLabels.page');
    $settingsPage = file_get_contents(dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/HomepageLabelsSettings.page');

    assertTrue(strpos($mainPage, 'Menu="Utilities"') !== false, 'Main page is registered in Utilities menu');
    assertTrue(strpos($settingsPage, 'Menu="Hidden"') !== false, 'Settings page uses Menu="Hidden" to avoid duplicate User Utilities icon');
    assertTrue(strpos($mainPage, '/Settings/HomepageLabels?tab=settings') !== false, 'Main page links to ?tab=settings');
    assertTrue(strpos($settingsPage, 'DOCKER_EDIT_OVERLAY') !== false, 'Settings page includes DOCKER_EDIT_OVERLAY configuration');
    assertTrue(strpos($settingsPage, '<input type="button" id="btn-done-settings" value="Done"') !== false, 'Settings page renders native input button for Done');
    assertFalse(strpos($settingsPage, '<a href="/Settings/HomepageLabels" class="button"') !== false, 'Settings page removes stretched anchor Done buttons');
    assertEqual(substr_count($settingsPage, 'name="submit_settings"'), 6, 'Settings page preserves per-section Apply buttons plus bottom Apply button');
    assertEqual(substr_count($settingsPage, 'id="btn-done-settings"'), 1, 'Settings page renders only a single Done button at the bottom');
    assertTrue(strpos($settingsPage, '<input type="button" id="btn-download-support-bundle"') !== false, 'Support bundle uses native input button instead of stretched anchor/button');
    assertFalse(strpos($settingsPage, 'class="button"') !== false, 'Settings page avoids Unraid stretched .button class');
    return true;
});

test('Embedded Overlay Editor mode (?embed=1) renders Close Overlay and Save & Apply split controls', function() {
    if (!function_exists('renderEditorForm')) {
        require_once dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/include/view_components.php';
    }
    $defaults = getDefaultPluginSettings();
    assertEqual($defaults['DOCKER_EDIT_OVERLAY'] ?? '', 'true', 'DOCKER_EDIT_OVERLAY defaults to true');

    $_GET['embed'] = '1';
    $html = renderEditorForm('Docker-Socket-Proxy', [], null, [], [], [], $defaults);
    unset($_GET['embed']);

    assertTrue(strpos($html, 'Close Overlay') !== false, 'Embedded editor renders Close Overlay button');
    assertTrue(strpos($html, 'Save &amp; Apply (Unraid Form)') !== false || strpos($html, 'Save & Apply (Unraid Form)') !== false, 'Embedded editor renders Save & Apply (Unraid Form) primary button');
    assertTrue(strpos($html, 'Save XML Only (No Restart)') !== false, 'Embedded editor drop-up offers Save XML Only (No Restart)');
    return true;
});

test('UI Usability Improvements (Unified Toolbar, Inactive Catalog Drawer, Dimmed Hints)', function() {
    if (!function_exists('renderTemplateToolbar')) {
        require_once dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/include/view_components.php';
    }
    $defaults = getDefaultPluginSettings();
    $presets = loadAllPresets();
    $userTemplates = loadUserTemplates();

    // 1. Unified Toolbar
    $toolbarHtml = renderTemplateToolbar($presets, $userTemplates, $defaults);
    assertTrue(strpos($toolbarHtml, 'id="unified-template-select"') !== false, 'Toolbar has unified template select');
    assertTrue(strpos($toolbarHtml, 'homepageApplyUnifiedTemplate()') !== false, 'Toolbar has unified Apply button');
    assertTrue(strpos($toolbarHtml, 'id="btn-apply-unified-template"') !== false, 'Toolbar Apply button has expected ID');
    assertTrue(strpos($toolbarHtml, 'id="btn-apply-unified-template" class="homepage-btn homepage-btn--apply-tpl" disabled="disabled"') !== false, 'Toolbar Apply button is disabled when no preset/template is selected');
    $mainPage = file_get_contents(dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/HomepageLabels.page');
    assertTrue(strpos($mainPage, 'button.homepage-btn--apply-tpl:disabled') !== false, 'Toolbar Apply button has disabled CSS rule');
    assertTrue(strpos($mainPage, 'function homepageSyncUnifiedApplyBtnState()') !== false, 'JS defines homepageSyncUnifiedApplyBtnState() to toggle Apply button');
    assertTrue(strpos($toolbarHtml, 'class="homepage-dropdown-item homepage-dropdown-item--disabled" id="manage-item-clone" aria-disabled="true"') !== false, 'Manage Clone item starts disabled until selection made');
    assertTrue(strpos($toolbarHtml, 'class="homepage-dropdown-item homepage-dropdown-item--disabled" id="manage-item-rename" aria-disabled="true"') !== false, 'Manage Rename item starts disabled until custom template selected');
    assertTrue(strpos($toolbarHtml, 'class="homepage-dropdown-item homepage-dropdown-item--disabled" id="manage-item-delete" aria-disabled="true"') !== false, 'Manage Delete item starts disabled until custom template selected');
    assertTrue(strpos($mainPage, '.homepage-dropdown-item--disabled') !== false, 'Disabled dropdown item CSS class defined');
    assertTrue(strpos($mainPage, "$('#manage-item-clone')") !== false && strpos($mainPage, "$('#manage-item-rename')") !== false && strpos($mainPage, "$('#manage-item-delete')") !== false, 'JS syncs Manage dropdown disabled states');
    assertTrue(strpos($toolbarHtml, 'id="manage-item-export" aria-disabled="true"') !== false, 'Manage Export item starts disabled when 0 custom templates exist');
    $toolbarWithCustom = renderTemplateToolbar($presets, ['templates' => ['custom_1' => ['name' => 'Custom', 'labels' => []]]], $defaults);
    assertTrue(strpos($toolbarWithCustom, 'id="manage-item-export" aria-disabled="false"') !== false, 'Manage Export item is enabled when custom templates exist');

    // Test Connection buttons disabled when URL empty, enabled when URL present
    $emptyUrlHtml = renderInteractiveFieldRow('homepage.widget.url', '', ['label' => 'Widget URL', 'type' => 'text'], false, true, null, 'widget');
    $filledUrlHtml = renderInteractiveFieldRow('homepage.widget.url', 'http://localhost:8080', ['label' => 'Widget URL', 'type' => 'text'], true, true, null, 'widget');
    $emptySiteMonHtml = renderInteractiveFieldRow('homepage.siteMonitor', '', ['label' => 'Site Monitor', 'type' => 'text'], false, false, null, 'health');
    $filledSiteMonHtml = renderInteractiveFieldRow('homepage.siteMonitor', 'http://localhost:8080', ['label' => 'Site Monitor', 'type' => 'text'], true, false, null, 'health');
    assertTrue(strpos($emptyUrlHtml, 'id="btn-test-conn-widget" class="homepage-btn homepage-btn--test-conn" disabled="disabled"') !== false, 'Widget Test button disabled when URL empty');
    assertTrue(strpos($filledUrlHtml, 'id="btn-test-conn-widget" class="homepage-btn homepage-btn--test-conn" title=') !== false, 'Widget Test button enabled when URL present');
    assertTrue(strpos($emptySiteMonHtml, 'id="btn-test-conn-health" class="homepage-btn homepage-btn--test-conn" disabled="disabled"') !== false, 'Health Test button disabled when URL empty');
    assertTrue(strpos($filledSiteMonHtml, 'id="btn-test-conn-health" class="homepage-btn homepage-btn--test-conn" title=') !== false, 'Health Test button enabled when URL present');

    assertTrue(strpos($mainPage, 'function homepageSyncTestConnButtons()') !== false, 'JS defines homepageSyncTestConnButtons()');
    assertTrue(strpos($mainPage, '.homepage-btn--test-conn:disabled') !== false, 'Test Connection button has disabled CSS rule');
    assertTrue(strpos($mainPage, 'button.homepage-btn--config:disabled') !== false, 'Config toolbar buttons have disabled CSS rule');
    assertTrue(strpos($mainPage, '.homepage-btn-reset-filters:disabled') !== false, 'Filter Clear All button has disabled CSS rule');
    assertTrue(strpos($mainPage, 'id="btn-export-services-yaml"') !== false && strpos($mainPage, 'id="btn-sync-services-yaml"') !== false, 'Dashboard services.yaml buttons have expected IDs');
    assertTrue(strpos($mainPage, 'id="btn-reset-filters" class="homepage-btn-reset-filters" disabled="disabled"') !== false, 'Filter Clear All button starts disabled');
    assertTrue(strpos($toolbarHtml, 'id="default-template-select"') !== false, 'Toolbar retains backward-compatible default-template-select');
    assertTrue(strpos($toolbarHtml, 'id="custom-template-select"') !== false, 'Toolbar retains backward-compatible custom-template-select');

    // 2. Dimmed Field Row
    $dimmedRowHtml = renderInteractiveFieldRow('homepage.widget.key', '', ['label' => 'API Key', 'type' => 'password', 'key_hint' => 'Settings -> Security'], false, false);
    assertTrue(strpos($dimmedRowHtml, 'homepage-dimmed-hint') !== false, 'Dimmed row renders click to enable hint');
    assertTrue(strpos($dimmedRowHtml, 'homepage-key-hint') !== false, 'API Key field renders where to find key hint');
    assertTrue(strpos($dimmedRowHtml, 'homepage-btn--remove-field" title="Deactivate and clear field" onclick="homepageDeactivateField(this)" style="display:none;"') !== false, 'Remove button hidden on dimmed row');

    // 3. Editor Form & Inactive Widget Catalog Drawer
    $formHtml = renderEditorForm('Sonarr', [], null, $presets, ['Media'], [], $defaults);
    assertTrue(strpos($formHtml, 'id="btn-toggle-other-widgets"') !== false, 'Editor has button to toggle other catalog fields');
    assertTrue(strpos($formHtml, 'id="widget-other-fields"') !== false, 'Editor retains widget-other-fields container');

    // 4. Dynamic Hook Link
    $hookFile = file_get_contents(dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/HomepageLabelsHook.page');
    assertTrue(strpos($hookFile, 'Edit Homepage Labels') !== false, 'Hook page supports dynamic Edit Homepage Labels');
    assertTrue(strpos($hookFile, 'Add Homepage Labels') !== false, 'Hook page supports Add Homepage Labels');
    return true;
});

test('Multi-source icon resolution prefixes (si-, sh-, mdi-) in view_components.php', function() {
    if (!function_exists('renderDashboardTable')) {
        require_once dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/include/view_components.php';
    }
    $summaries = [
        [
            'name'             => 'test-simpleicons',
            'displayName'      => 'Test SimpleIcons',
            'repository'       => 'test/repo',
            'templateIcon'     => '',
            'discoveryActive'  => true,
            'group'            => 'Services',
            'icon'             => 'si-docker',
            'href'             => 'http://127.0.0.1:8080',
            'widgetType'       => '',
            'widgetConfigured' => false,
            'hasHealth'        => false,
            'hasBackup'        => false,
            'pendingRecreate'  => false,
            'labelCount'       => 2,
            'error'            => null,
        ],
        [
            'name'             => 'test-selfhst',
            'displayName'      => 'Test Selfhst',
            'repository'       => 'test/repo',
            'templateIcon'     => '',
            'discoveryActive'  => true,
            'group'            => 'Services',
            'icon'             => 'sh-sonarr',
            'href'             => 'http://127.0.0.1:8989',
            'widgetType'       => '',
            'widgetConfigured' => false,
            'hasHealth'        => false,
            'hasBackup'        => false,
            'pendingRecreate'  => false,
            'labelCount'       => 2,
            'error'            => null,
        ],
        [
            'name'             => 'test-mdi',
            'displayName'      => 'Test MDI',
            'repository'       => 'test/repo',
            'templateIcon'     => '',
            'discoveryActive'  => true,
            'group'            => 'Services',
            'icon'             => 'mdi-server',
            'href'             => 'http://127.0.0.1:9000',
            'widgetType'       => '',
            'widgetConfigured' => false,
            'hasHealth'        => false,
            'hasBackup'        => false,
            'pendingRecreate'  => false,
            'labelCount'       => 2,
            'error'            => null,
        ],
        [
            'name'             => 'test-local',
            'displayName'      => 'Test Local',
            'repository'       => 'test/repo',
            'templateIcon'     => '',
            'discoveryActive'  => true,
            'group'            => 'Services',
            'icon'             => '/icons/urbackup.png',
            'href'             => 'http://127.0.0.1:9000',
            'widgetType'       => '',
            'widgetConfigured' => false,
            'hasHealth'        => false,
            'hasBackup'        => false,
            'pendingRecreate'  => false,
            'labelCount'       => 2,
            'error'            => null,
        ],
    ];

    $html = renderDashboardTable($summaries);
    assertTrue(strpos($html, 'class="homepage-row-actions"') !== false, 'Dashboard row actions use flex container');
    assertTrue(strpos($html, 'cdn.jsdelivr.net/npm/simple-icons@latest/icons/docker.svg') !== false, 'Resolves si- prefix to Simple Icons CDN');
    assertTrue(strpos($html, 'cdn.jsdelivr.net/gh/selfhst/icons/svg/sonarr.svg') !== false, 'Resolves sh- prefix to Selfh.st CDN');
    assertTrue(strpos($html, 'cdn.jsdelivr.net/npm/@mdi/svg@latest/svg/server.svg') !== false, 'Resolves mdi- prefix to MDI CDN');
    assertTrue(strpos($html, 'apply_labels.php?action=get_icon_thumb') !== false, 'Resolves local icon path to get_icon_thumb stream');
    return true;
});

test('Secret fields render single reveal toggle without redundant inline mask checkbox', function() {
    if (!function_exists('renderInteractiveFieldRow')) {
        require_once dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/include/view_components.php';
    }
    $secretHtml = renderInteractiveFieldRow(
        'homepage.widget.key',
        'super-secret-api-key',
        ['label' => 'API Key', 'type' => 'password', 'mask' => true],
        true,
        false
    );

    assertTrue(strpos($secretHtml, '<input type="password"') !== false, 'Secret field renders as password input');
    assertTrue(strpos($secretHtml, 'homepage-btn--secret-toggle" title="Show secret"') !== false, 'Secret field renders single reveal toggle button');
    assertTrue(strpos($secretHtml, 'class="cfg-attr-mask"') !== false, 'Config drawer mask select is present');
    assertTrue(strpos($secretHtml, '<option value="true" selected>Yes</option>') !== false, 'Config drawer Password Mask defaults to Yes');
    assertFalse(strpos($secretHtml, 'homepage-mask-toggle') !== false, 'Redundant inline homepage-mask-toggle checkbox is removed');

    // Verify non-sensitive fields (Display Name, Homepage Icon, External URL) do NOT render secret toggle button
    $nameHtml = renderInteractiveFieldRow(
        'homepage.name',
        'binhex-urbackup',
        ['label' => 'Display Name', 'type' => 'text', 'required' => true, 'mask' => false],
        true,
        true
    );
    assertFalse(strpos($nameHtml, 'homepage-btn--secret-toggle') !== false, 'Non-sensitive field (Display Name) does not render secret toggle button');

    $iconHtml = renderInteractiveFieldRow(
        'homepage.icon',
        'urbackup.png',
        ['label' => 'Homepage Icon', 'type' => 'text', 'required' => false, 'mask' => false],
        true,
        false
    );
    assertFalse(strpos($iconHtml, 'homepage-btn--secret-toggle') !== false, 'Non-sensitive field (Homepage Icon) does not render secret toggle button');

    // Verify sensitive field with explicit Mask="false" respects unmasked config while keeping secret toggle hidden
    $explicitUnmaskedHtml = renderInteractiveFieldRow(
        'homepage.widget.key',
        'unmasked-api-key',
        ['label' => 'API Key', 'type' => 'password', 'mask' => true],
        true,
        false,
        null,
        'widget',
        [],
        [],
        '',
        ['mask' => 'false']
    );
    assertTrue(strpos($explicitUnmaskedHtml, '<input type="text"') !== false, 'Sensitive field with explicit Mask=false renders as text input');
    assertTrue(strpos($explicitUnmaskedHtml, '<option value="false" selected>No</option>') !== false, 'Config drawer Password Mask selects No when explicitly set to false');
    assertTrue(strpos($explicitUnmaskedHtml, 'homepage-btn--secret-toggle" title="Show secret" onclick="homepageToggleSecretVisibility(this)" style="display:none;"') !== false, 'Sensitive field with explicit Mask=false keeps secret toggle button hidden');

    $defaults = getDefaultPluginSettings();
    $presets = loadAllPresets();
    $formHtml = renderEditorForm('Sonarr', [
        'homepage.custom.apikey' => ['value' => 'abc123', 'mask' => 'true'],
    ], null, $presets, ['Media'], [], $defaults);
    assertFalse(strpos($formHtml, 'homepage-mask-toggle') !== false, 'Custom secret row does not render redundant inline homepage-mask-toggle checkbox');
    assertFalse(strpos($formHtml, 'homepage-mockup-wrapper') !== false, 'Card mockup is removed from editor form');
    return true;
});

test('Group combobox CSS/JS fixes and read-only settings.yaml scan integration', function() {
    if (!function_exists('renderInteractiveFieldRow')) {
        require_once dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/include/view_components.php';
    }

    $mainPage = file_get_contents(dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/HomepageLabels.page');
    assertTrue(strpos($mainPage, 'button.homepage-combobox-toggle') !== false, 'Tag-qualified combobox toggle selector overrides Unraid button rules');
    assertTrue(strpos($mainPage, 'min-width: 0 !important;') !== false, 'Combobox toggle resets Unraid button min-width');
    assertTrue(strpos($mainPage, 'homepageFilterCombobox(true)') !== false, 'Combobox open/focus reveals all groups without hiding siblings');
    assertTrue(strpos($mainPage, 'homepageScanSettingsGroups') !== false, 'Main page defines homepageScanSettingsGroups handler');
    assertTrue(strpos($mainPage, 'getCombinedGroupSuggestions($settings)') !== false, 'Main page passes combined settings.yaml + template group suggestions');
    assertTrue(preg_match('/\.homepage-section\s*\{[^}]*overflow:\s*visible;/s', $mainPage) === 1, 'Accordion section allows combobox dropdown overflow');
    assertTrue(preg_match('/\.homepage-combobox-menu\s*\{[^}]*color:\s*var\(--text-color,\s*inherit\);/s', $mainPage) === 1, 'Combobox menu inherits theme text color across White and Black themes');
    assertFalse(strpos($mainPage, 'color: #e0e0e0 !important;') !== false, 'Combobox items do not hardcode dark-mode-only color override');
    assertFalse(strpos($mainPage, 'color: #222222;') !== false, 'Combobox items do not hardcode light-mode-only color override');
    assertTrue(strpos($mainPage, '.homepage-root select option') !== false, 'Main page styles native select options for White and Black themes');
    assertFalse(strpos($mainPage, 'html.black select.homepage-template-select') !== false, 'Template select removes conflicting dark-mode-only override');
    assertFalse(strpos($mainPage, 'html.black input.custom-key') !== false, 'Custom key inputs remove conflicting dark-mode-only override');

    // Settings page includes HOMEPAGE_SETTINGS_FILE_PATH and theme-adaptive select option styling
    $settingsPage = file_get_contents(dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/HomepageLabelsSettings.page');
    assertTrue(strpos($settingsPage, 'HOMEPAGE_SETTINGS_FILE_PATH') !== false, 'Settings page includes HOMEPAGE_SETTINGS_FILE_PATH input');
    assertTrue(strpos($settingsPage, '.homepage-root select option') !== false, 'Settings page styles native select options for White and Black themes');

    // Batch log uses dark terminal surface matching #e0e0e0 log lines
    $batchModalHtml = renderBatchProgressModal();
    assertTrue(strpos($batchModalHtml, 'id="homepage-batch-log" style="background:#1e1e1e;color:#e0e0e0;') !== false, 'Batch progress log pairs dark terminal surface with light text across all themes');

    // Render group row with structured layout suggestions
    $structuredSuggestions = [
        'layout_groups' => [
            ['name' => 'NAS', 'parent' => null, 'has_children' => false],
            ['name' => 'Status', 'parent' => null, 'has_children' => true],
            ['name' => 'Health', 'parent' => 'Status', 'has_children' => false],
        ],
        'template_groups' => ['Media'],
        'all_groups'      => ['NAS', 'Status', 'Health', 'Media'],
        'settings_path'   => '/mnt/user/appdata/homepage/settings.yaml',
        'settings_found'  => true,
    ];
    $groupHtml = renderInteractiveFieldRow(
        'homepage.group',
        'Services',
        ['label' => 'Group', 'type' => 'text', 'required' => true, 'mask' => false],
        true,
        true,
        null,
        'core',
        $structuredSuggestions
    );
    assertTrue(strpos($groupHtml, 'id="homepage-group-input"') !== false, 'Group input rendered');
    assertTrue(strpos($groupHtml, 'id="btn-scan-homepage-groups"') !== false, 'Read-only Scan button rendered next to Group input');
    assertTrue(strpos($groupHtml, 'From settings.yaml') !== false, 'Combobox menu renders settings.yaml section');
    assertTrue(strpos($groupHtml, 'in Status') !== false, 'Nested subgroup renders parent badge hint');
    assertTrue(strpos($groupHtml, 'From Container Templates') !== false, 'Combobox menu renders container templates section');

    // apply_labels.php includes read-only scan_homepage_groups without taking user file paths
    $applyScript = file_get_contents(dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/scripts/apply_labels.php');
    assertTrue(strpos($applyScript, "case 'scan_homepage_groups':") !== false, 'apply_labels.php exposes scan_homepage_groups endpoint');
    assertFalse(strpos($applyScript, 'scanHomepageLayoutGroups($settings, $_') !== false, 'scan_homepage_groups does not accept user-supplied file paths');
    return true;
});

test('Dimmed field rows allow full-row click activation and clean deactivation', function() {
    if (!function_exists('renderInteractiveFieldRow')) {
        require_once dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/include/view_components.php';
    }

    $pingHtml = renderInteractiveFieldRow(
        'homepage.ping',
        '',
        ['label' => 'Ping Target', 'type' => 'text', 'placeholder' => 'IP or hostname to ping', 'help' => 'Host or IP address for ICMP / TCP ping status monitoring.'],
        false,
        false,
        null,
        'health'
    );
    assertTrue(strpos($pingHtml, '<div class="homepage-field-input-col">') !== false, 'Input column does not block click propagation to field row');
    assertFalse(strpos($pingHtml, '<div class="homepage-field-input-col" onclick="event.stopPropagation()">') !== false, 'Legacy stopPropagation removed from input column');

    $mainPage = file_get_contents(dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/HomepageLabels.page');
    assertTrue(strpos($mainPage, '.homepage-field-row.homepage-field--dimmed::after') !== false, 'CSS renders full-row gray overlay on dimmed rows');
    assertTrue(strpos($mainPage, '.homepage-field-row.homepage-field--dimmed *') !== false && strpos($mainPage, 'pointer-events: none !important;') !== false, 'CSS blocks child hover and pointer events on dimmed rows');
    assertTrue(strpos($mainPage, '.homepage-field-row.homepage-field--dimmed .homepage-btn--field-config') !== false, 'CSS hides Config button on dimmed rows');
    assertTrue(strpos($mainPage, '.homepage-field-row.homepage-field--active .homepage-dimmed-hint') !== false, 'CSS hides Click to enable hint on active rows');
    assertTrue(strpos($mainPage, "justDeactivated") !== false, 'JS guards against immediate re-activation after clicking remove');
    return true;
});

test('Split Save & Apply button renders unified drop-up menu across modes and Overlay Native Apply integration', function() {
    if (!function_exists('renderEditorForm')) {
        require_once dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/include/view_components.php';
    }
    $defaults = getDefaultPluginSettings();

    // 1. Embed mode (?embed=1) renders split button without duplicate left Save XML button
    $_GET['embed'] = '1';
    $embedHtml = renderEditorForm('Docker-Socket-Proxy', [], null, [], [], [], $defaults);
    unset($_GET['embed']);

    assertFalse(strpos($embedHtml, 'id="btn-save-xml"') !== false, 'Duplicate left Save XML button removed in embed mode');
    assertTrue(strpos($embedHtml, 'id="homepage-save-split-wrap"') !== false, 'Embed editor renders split button wrapper');
    assertTrue(strpos($embedHtml, 'id="btn-save-apply"') !== false, 'Embed editor renders primary Save & Apply button');
    assertTrue(strpos($embedHtml, 'id="btn-save-apply-toggle"') !== false, 'Embed editor renders split dropdown toggle button');
    assertTrue(strpos($embedHtml, 'id="homepage-save-apply-menu"') !== false, 'Embed editor renders split drop-up menu');
    assertTrue(strpos($embedHtml, 'class="homepage-split-menu-item homepage-split-menu-item--active" data-apply-mode="native"') !== false, 'Embed defaults active option to native Unraid Form');
    assertTrue(strpos($embedHtml, 'class="homepage-split-menu-item" data-apply-mode="recreate"') !== false, 'Embed includes Recreate Container option');
    assertTrue(strpos($embedHtml, 'class="homepage-split-menu-item" data-apply-mode="xml"') !== false, 'Embed includes Save XML Only option');

    // 2. Standalone mode uses same 3-item list, disables native form option, defaults active to recreate
    unset($_GET['embed']);
    $standaloneHtml = renderEditorForm('Docker-Socket-Proxy', [], null, [], [], [], $defaults);
    assertFalse(strpos($standaloneHtml, 'id="btn-save-xml"') !== false, 'Duplicate left Save XML button removed in standalone mode');
    assertTrue(strpos($standaloneHtml, 'id="homepage-save-apply-menu"') !== false, 'Standalone editor renders split drop-up menu');
    assertTrue(strpos($standaloneHtml, 'class="homepage-split-menu-item homepage-split-menu-item--disabled" data-apply-mode="native" role="menuitem" disabled="disabled"') !== false, 'Standalone shows Unraid Form option disabled');
    assertTrue(strpos($standaloneHtml, 'class="homepage-split-menu-item homepage-split-menu-item--active" data-apply-mode="recreate"') !== false, 'Standalone defaults active option to Recreate Container');
    assertTrue(strpos($standaloneHtml, 'class="homepage-split-menu-item" data-apply-mode="xml"') !== false, 'Standalone includes Save XML Only (No Restart) option');

    // 3. Upward drop-up CSS and JS handlers in HomepageLabels.page
    $mainPage = file_get_contents(dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/HomepageLabels.page');
    assertTrue(strpos($mainPage, 'bottom: calc(100% + 6px);') !== false, 'Split menu opens upward above sticky action bar');
    assertTrue(strpos($mainPage, 'homepage-split-menu-item--disabled') !== false, 'CSS styles permanently disabled split menu items');
    assertTrue(strpos($mainPage, 'function homepageRunPrimaryApply()') !== false, 'Primary split button click handler exists');
    assertTrue(strpos($mainPage, 'function homepageSaveAndNativeApply()') !== false, 'Native form apply handler exists');
    assertTrue(strpos($mainPage, 'function homepageToggleSaveMenu(event)') !== false, 'Drop-up menu toggle handler exists');
    assertTrue(strpos($mainPage, 'triggerNativeApply: shouldTriggerNative') !== false, 'Embed save posts triggerNativeApply flag to parent');
    assertTrue(strpos($mainPage, '.homepage-actions-bar input, .homepage-actions-bar button:not(.homepage-split-menu-item--disabled)') !== false, 'Action bar button disable selector preserves disabled menu items');

    // 4. Native Apply button detection & trigger in HomepageLabelsHook.page
    $hookPage = file_get_contents(dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/HomepageLabelsHook.page');
    assertTrue(strpos($hookPage, 'function hpFindDockerForm()') !== false, 'Hook page locates Unraid Docker form');
    assertFalse(strpos($hookPage, "AddContainer\"], form').first()") !== false, 'Hook page does not match arbitrary fallback forms on post-submit result page');
    assertTrue(strpos($hookPage, 'a[href*="addConfigPopup"]') !== false, 'Hook page matches addConfigPopup href link');
    assertTrue(strpos($hookPage, 'function hpMarkDockerFormDirty()') !== false, 'Hook page signals form dirty state');
    assertTrue(strpos($hookPage, '[id^="ConfigNum"]') !== false, 'Hook page targets Unraid #ConfigNum config wrappers');
    assertTrue(strpos($hookPage, '[data-hp-injected="1"]') !== false, 'Hook page matches fallback-injected config wrappers');
    assertTrue(strpos($hookPage, 'var roots = $scope.length ? [$scope, $(document)] : [$(document)];') !== false, 'Hook page searches Docker form strictly before document root');
    assertTrue(strpos($hookPage, 'input[name="confType[]"]') !== false, 'Hook page supports Unraid hidden confType[] inputs');
    assertTrue(strpos($hookPage, "typeof makeConfig === 'function'") !== false, 'Hook page uses Unraid makeConfig() + #configLocation for new labels');
    assertTrue(strpos($hookPage, '$(\'input[name="contName"]\').trigger(\'change\')') !== false || strpos($hookPage, "\$('input[name=\"contName\"]") !== false || strpos($hookPage, "name=\"contName\"") !== false, 'Hook page triggers contName change to unlock native Apply');
    assertTrue(strpos($hookPage, ':not([name="dryRun"])') !== false, 'Hook page excludes Authoring Mode dryRun Save button');
    assertTrue(strpos($hookPage, 'function hpFindNativeApplyButton()') !== false, 'Hook page defines native Apply button lookup');
    assertTrue(strpos($hookPage, 'if (data.triggerNativeApply === true)') !== false, 'Hook page handles triggerNativeApply postMessage');
    return true;
});


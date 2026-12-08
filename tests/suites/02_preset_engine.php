<?php
/**
 * Suite 02: Preset Engine, URL Resolution & Services Export
 */

// ----------------------------------------------------
suite('Preset Engine Resolution & Matching');
// ----------------------------------------------------
test('matchPreset() exact match', function() {
    $preset = matchPreset('linuxserver/sonarr:latest');
    assertTrue($preset !== null, 'Preset found');
    assertEqual($preset['name'], 'Sonarr', 'Preset name');
    assertEqual($preset['match_type'], 'exact', 'Match type exact');
    assertEqual($preset['widget']['type'], 'sonarr', 'Widget type');
    return true;
});

test('matchPreset() alias match (hotio/sonarr)', function() {
    $preset = matchPreset('hotio/sonarr:v4');
    assertTrue($preset !== null, 'Preset found');
    assertEqual($preset['name'], 'Sonarr', 'Preset name');
    assertEqual($preset['match_type'], 'alias', 'Match type alias');
    return true;
});

test('matchPreset() keyword match from repo tail', function() {
    $preset = matchPreset('customuser/radarr:develop');
    assertTrue($preset !== null, 'Preset found');
    assertEqual($preset['name'], 'Radarr', 'Preset name');
    assertEqual($preset['match_type'], 'keyword', 'Match type keyword');
    return true;
});

test('matchPreset() returns null for unrecognized repository', function() {
    $preset = matchPreset('some/completely-unheard-of-tool:1.0');
    assertEqual($preset, null, 'Unrecognized repo returns null');
    return true;
});

test('matchPreset() successfully resolves community application presets', function() {
    $expectedApps = [
        'linuxserver/overseerr'                => 'Overseerr',
        'sctx/overseerr'                       => 'Overseerr',
        'fallenbagel/jellyseerr'               => 'Jellyseerr',
        'ghcr.io/tautulli/tautulli'            => 'Tautulli',
        'ghcr.io/advplyr/audiobookshelf'       => 'Audiobookshelf',
        'linuxserver/transmission'             => 'Transmission',
        'ghcr.io/paperless-ngx/paperless-ngx'  => 'Paperless-ngx',
        'alexjustesen/speedtest-tracker'       => 'Speedtest-Tracker',
        'vaultwarden/server'                   => 'Vaultwarden',
        'jvmilazz0/kavita'                     => 'Kavita',
        'gotson/komga'                         => 'Komga',
    ];

    foreach ($expectedApps as $repo => $expectedName) {
        $preset = matchPreset($repo);
        assertTrue($preset !== null, "Preset resolved for {$repo}");
        assertEqual($preset['name'], $expectedName, "Name matches {$expectedName}");
    }
    return true;
});

// ----------------------------------------------------
suite('URL and Internal URL Resolution');
// ----------------------------------------------------
test('resolveUrl() resolves [IP] and [PORT:xxxx] placeholders', function() {
    $res = readTemplate('plex');
    $meta = getContainerMeta($res['doc']);
    $settings = ['BASE_HOST' => '10.0.0.5', 'BASE_SCHEME' => 'http'];
    $url = resolveUrl($meta, $settings);
    assertEqual($url, 'http://10.0.0.5:32400/web', 'Resolved WebUI URL');

    // Test scheme-less WebUI prefixing with BASE_SCHEME
    $metaCustom = ['WebUI' => '[IP]:8080/app', 'Ports' => ['8080' => '8080']];
    $urlHttps = resolveUrl($metaCustom, ['BASE_HOST' => '10.0.0.5', 'BASE_SCHEME' => 'https']);
    assertEqual($urlHttps, 'https://10.0.0.5:8080/app', 'Resolved scheme-less URL with https scheme');

    // Test already-specified https scheme preserved
    $metaHttps = ['WebUI' => 'https://[IP]:8443', 'Ports' => ['8443' => '8443']];
    $urlExplicit = resolveUrl($metaHttps, ['BASE_HOST' => '10.0.0.5', 'BASE_SCHEME' => 'http']);
    assertEqual($urlExplicit, 'https://10.0.0.5:8443', 'Preserves existing https scheme');
    return true;
});

test('resolveUrl() cleans up trailing colon when port placeholder is unmapped', function() {
    $meta = ['WebUI' => 'http://[IP]:[PORT]/', 'Ports' => []];
    $settings = ['BASE_HOST' => '10.0.0.10', 'BASE_SCHEME' => 'http'];
    $url = resolveUrl($meta, $settings);
    assertEqual($url, 'http://10.0.0.10/', 'Dangling colon removed without stripping protocol colon');
    return true;
});

test('resolveUrl() and resolveInternalUrl() format IPv6 addresses in bracket notation', function() {
    $meta = ['WebUI' => 'http://[IP]:[PORT:8080]/app', 'Ports' => ['8080' => '8080']];
    $settings = ['BASE_HOST' => '2001:db8::1', 'BASE_SCHEME' => 'http', 'INTERNAL_URL_MODE' => 'host_port'];
    
    $url = resolveUrl($meta, $settings);
    assertEqual($url, 'http://[2001:db8::1]:8080/app', 'IPv6 formatted with brackets in resolveUrl');

    $internalUrl = resolveInternalUrl('test-app', 8080, $meta, $settings);
    assertEqual($internalUrl, 'http://[2001:db8::1]:8080', 'IPv6 formatted with brackets in resolveInternalUrl');
    return true;
});

test('resolveInternalUrl() in host_port mode', function() {
    $res = readTemplate('sonarr');
    $meta = getContainerMeta($res['doc']);
    $settings = ['BASE_HOST' => '192.168.1.200', 'BASE_SCHEME' => 'http', 'INTERNAL_URL_MODE' => 'host_port'];
    $url = resolveInternalUrl('sonarr', 8989, $meta, $settings);
    assertEqual($url, 'http://192.168.1.200:8989', 'Internal host_port URL');
    return true;
});

test('resolveInternalUrl() in container_network mode', function() {
    $res = readTemplate('sonarr');
    $meta = getContainerMeta($res['doc']);
    $settings = ['BASE_HOST' => '192.168.1.200', 'BASE_SCHEME' => 'http', 'INTERNAL_URL_MODE' => 'container_network'];
    $url = resolveInternalUrl('sonarr', 8989, $meta, $settings);
    assertEqual($url, 'http://sonarr:8989', 'Internal container_network URL');
    return true;
});

test('getQuickFillUrls() calculates IP, Host, Container and WebUI URLs accurately', function() {
    $meta = [
        'WebUI' => 'http://[IP]:[PORT:8989]/',
        'Ports' => ['8989' => '8989']
    ];
    $settings = [
        'BASE_HOST' => '192.168.1.150',
        'BASE_SCHEME' => 'http',
        'INTERNAL_URL_MODE' => 'host_port'
    ];

    $quickUrls = getQuickFillUrls('Sonarr-PVR', $meta, $settings, 8989);
    assertTrue(is_array($quickUrls), 'Returns array of URLs');
    assertEqual($quickUrls['ipUrl'], 'http://192.168.1.150:8989', 'ipUrl formatted correctly');
    assertEqual($quickUrls['containerUrl'], 'http://Sonarr-PVR:8989', 'containerUrl formatted with internal container name');
    assertEqual($quickUrls['webuiUrl'], 'http://192.168.1.150:8989/', 'webuiUrl resolved from WebUI template');
    return true;
});

// ----------------------------------------------------
suite('Default Label Generation');
// ----------------------------------------------------
test('generateDefaultLabels() creates complete label suite from preset', function() {
    $res = readTemplate('sonarr');
    $meta = getContainerMeta($res['doc']);
    $preset = matchPreset($meta['Repository']);
    $settings = ['BASE_HOST' => '192.168.1.50', 'BASE_SCHEME' => 'http'];
    $labels = generateDefaultLabels('sonarr', $preset, $meta, [], $settings);

    assertTrue(isset($labels['homepage.name']), 'homepage.name generated');
    assertEqual($labels['homepage.name']['value'], 'Sonarr', 'homepage.name value');
    assertTrue(isset($labels['homepage.icon']), 'homepage.icon generated');
    assertEqual($labels['homepage.icon']['value'], 'sonarr.svg', 'homepage.icon value');
    assertTrue(isset($labels['homepage.widget.type']), 'homepage.widget.type generated');
    assertEqual($labels['homepage.widget.type']['value'], 'sonarr', 'homepage.widget.type value');
    assertTrue(isset($labels['homepage.widget.key']), 'homepage.widget.key generated');
    assertEqual($labels['homepage.widget.key']['mask'], 'true', 'API key is masked');
    return true;
});

test('generateDefaultLabels() falls back to "Services" group when unmapped and no existing labels', function() {
    $meta = ['Name' => 'my-unmapped-app', 'Repository' => 'custom/unmapped', 'WebUI' => '', 'Ports' => []];
    $settings = ['BASE_HOST' => '192.168.1.10', 'BASE_SCHEME' => 'http'];
    $labels = generateDefaultLabels('my-unmapped-app', null, $meta, [], $settings);

    assertTrue(isset($labels['homepage.group']), 'homepage.group key is generated');
    assertEqual($labels['homepage.group']['value'], 'Services', 'Unrecognized app defaults to Services group');
    return true;
});

// ----------------------------------------------------
suite('Diff Calculation Engine');
// ----------------------------------------------------
test('compareHomepageLabels() identifies unchanged labels', function() {
    $existing = [
        'homepage.name' => ['value' => 'Sonarr', 'mask' => 'false'],
        'homepage.icon' => ['value' => 'sonarr.svg', 'mask' => 'false'],
    ];
    $incoming = [
        'homepage.name' => ['value' => 'Sonarr', 'mask' => 'false'],
        'homepage.icon' => ['value' => 'sonarr.svg', 'mask' => 'false'],
    ];
    $diff = compareHomepageLabels($existing, $incoming);
    assertFalse($diff['changed'], 'Should have no changes');
    assertEqual($diff['unchanged'], 2, 'Unchanged count');
    assertEqual($diff['added'], 0, 'Added count');
    assertEqual($diff['modified'], 0, 'Modified count');
    assertEqual($diff['removed'], 0, 'Removed count');
    return true;
});

test('compareHomepageLabels() identifies added, modified, and removed labels', function() {
    $existing = [
        'homepage.name' => ['value' => 'Sonarr', 'mask' => 'false'],
        'homepage.icon' => ['value' => 'sonarr.svg', 'mask' => 'false'],
        'homepage.old'  => ['value' => 'to-be-removed', 'mask' => 'false'],
    ];
    $incoming = [
        'homepage.name'  => ['value' => 'Sonarr PVR', 'mask' => 'false'],
        'homepage.icon'  => ['value' => 'sonarr.svg', 'mask' => 'false'],
        'homepage.group' => ['value' => 'Media', 'mask' => 'false'],
    ];
    $diff = compareHomepageLabels($existing, $incoming);
    assertTrue($diff['changed'], 'Should report changes');
    assertEqual($diff['added'], 1, 'Added count');
    assertEqual($diff['modified'], 1, 'Modified count');
    assertEqual($diff['removed'], 1, 'Removed count');
    assertEqual($diff['unchanged'], 1, 'Unchanged count');
    assertEqual($diff['diffs']['homepage.group'], 'added', 'Diff mark added');
    assertEqual($diff['diffs']['homepage.name'], 'modified', 'Diff mark modified');
    assertEqual($diff['diffs']['homepage.old'], 'removed', 'Diff mark removed');
    assertEqual($diff['diffs']['homepage.icon'], 'unchanged', 'Diff mark unchanged');
    return true;
});

test('getAllKnownHomepageFields() includes all extended fields across sections', function() {
    $catalog = getAllKnownHomepageFields();

    assertTrue(isset($catalog['display']['homepage.pod']), 'homepage.pod defined in display section');
    assertTrue(isset($catalog['display']['homepage.tab']), 'homepage.tab defined in display section');
    assertTrue(isset($catalog['health']['homepage.siteMonitor.method']), 'homepage.siteMonitor.method defined in health section');
    assertTrue(isset($catalog['health']['homepage.siteMonitor.status']), 'homepage.siteMonitor.status defined in health section');
    assertTrue(isset($catalog['health']['homepage.siteMonitor.headers']), 'homepage.siteMonitor.headers defined in health section');
    assertTrue(isset($catalog['widget_known']['homepage.widget.fields']), 'homepage.widget.fields defined in widget_known section');
    return true;
});

// ----------------------------------------------------
suite('Connection Testing & Services YAML Export');
// ----------------------------------------------------
test('probeHttpConnection() rejects malformed URLs fail-closed', function() {
    $res = probeHttpConnection('not-a-valid-url');
    assertEqual($res['success'], false, 'Invalid URL reports failure');
    assertEqual($res['http_code'], 0, 'HTTP code is 0');
    assertTrue(strpos($res['message'], 'Invalid URL') !== false, 'Error message mentions invalid URL');

    $fileRes = probeHttpConnection('file:///etc/passwd');
    assertEqual($fileRes['success'], false, 'file:// scheme rejected');
    assertEqual($fileRes['http_code'], 0, 'file:// HTTP code is 0');
    assertTrue(strpos($fileRes['message'], 'Only http and https protocols are supported') !== false, 'Rejects file:// scheme');

    $gopherRes = probeHttpConnection('gopher://127.0.0.1:11211');
    assertEqual($gopherRes['success'], false, 'gopher:// scheme rejected');
    return true;
});

test('yamlEscape() correctly handles scalars and strings with special characters', function() {
    assertEqual(yamlEscape(123), '123', 'Number unchanged');
    assertEqual(yamlEscape(true), 'true', 'Boolean true formatted');
    assertEqual(yamlEscape(false), 'false', 'Boolean false formatted');
    assertEqual(yamlEscape('SimpleText'), 'SimpleText', 'Simple text unquoted');
    assertEqual(yamlEscape('Text: With Colon'), '"Text: With Colon"', 'Special colon character quoted');
    assertEqual(yamlEscape('Text "with" quotes'), '"Text \\"with\\" quotes"', 'Quotes escaped');
    return true;
});

test('generateServicesYaml() compiles active containers into valid Homepage services YAML', function() {
    $containers = [
        [
            'name'  => 'sonarr',
            'group' => 'Media',
            'labels'=> [
                'homepage.name'        => ['value' => 'Sonarr', 'mask' => 'false'],
                'homepage.group'       => ['value' => 'Media', 'mask' => 'false'],
                'homepage.icon'        => ['value' => 'sonarr.png', 'mask' => 'false'],
                'homepage.href'        => ['value' => 'http://192.168.1.100:8989', 'mask' => 'false'],
                'homepage.widget.type' => ['value' => 'sonarr', 'mask' => 'false'],
                'homepage.widget.url'  => ['value' => 'http://192.168.1.100:8989', 'mask' => 'false'],
                'homepage.widget.key'  => ['value' => '123456789', 'mask' => 'true'],
            ]
        ],
        [
            'name'  => 'qbittorrent',
            'group' => 'Downloads',
            'labels'=> [
                'homepage.name'  => ['value' => 'qBittorrent', 'mask' => 'false'],
                'homepage.group' => ['value' => 'Downloads', 'mask' => 'false'],
                'homepage.icon'  => ['value' => 'qbittorrent.png', 'mask' => 'false'],
            ]
        ]
    ];

    $yaml = generateServicesYaml($containers);
    assertTrue(is_string($yaml), 'YAML output is string');
    assertTrue(strpos($yaml, '- Media:') !== false, 'Media group header exists');
    assertTrue(strpos($yaml, '- Sonarr:') !== false, 'Sonarr service entry exists');
    assertTrue(strpos($yaml, 'widget:') !== false, 'Widget section exists');
    assertTrue(strpos($yaml, 'type: sonarr') !== false, 'Widget type exists');
    assertTrue(strpos($yaml, 'key: "123456789"') !== false || strpos($yaml, 'key: 123456789') !== false, 'Widget key preserved');
    assertTrue(strpos($yaml, '- Downloads:') !== false, 'Downloads group header exists');
    assertTrue(strpos($yaml, '- qBittorrent:') !== false, 'qBittorrent service entry exists');
    return true;
});

test('renderBulkGroupModal() generates markup containing existing groups and input', function() {
    if (!function_exists('renderBulkGroupModal')) {
        require_once dirname(__DIR__, 2) . '/src/usr/local/emhttp/plugins/homepage-labels/include/view_components.php';
    }
    $html = renderBulkGroupModal(['Media', 'Downloads', 'Services']);
    assertTrue(strpos($html, 'id="homepage-bulk-group-modal"') !== false, 'Modal ID exists');
    assertTrue(strpos($html, 'id="homepage-bulk-group-input"') !== false, 'Input field exists');
    assertTrue(strpos($html, '<option value="Media">Media</option>') !== false, 'Media group option exists');
    return true;
});

test('batch_set_group writes updated group across fixture templates', function() use ($fixturesSrc, $templatesDir) {
    $cName = 'sonarr';
    $readRes = readTemplate($cName);
    assertTrue($readRes['success'], 'Fixture template read');

    $existing = getHomepageLabels($readRes['doc']);
    $existing['homepage.group'] = ['value' => 'NewGroupTesting', 'mask' => 'false'];

    $writeRes = writeHomepageLabels($cName, $existing, false, true);
    assertTrue($writeRes['success'], 'Write success');

    $checkRes = readTemplate($cName);
    $updatedLabels = getHomepageLabels($checkRes['doc']);
    assertEqual($updatedLabels['homepage.group']['value'], 'NewGroupTesting', 'Group successfully updated in template');

    // Reset sonarr fixture so subsequent tests have pristine template
    copy($fixturesSrc . DIRECTORY_SEPARATOR . 'my-sonarr.xml', $templatesDir . DIRECTORY_SEPARATOR . 'my-sonarr.xml');
    return true;
});

test('getIconCandidateDirectories() and resolveCustomIconsHostDir() discovery', function() use ($sandboxDir) {
    $mockIconDir = $sandboxDir . DIRECTORY_SEPARATOR . 'custom_icons';
    if (!is_dir($mockIconDir)) {
        mkdir($mockIconDir, 0777, true);
    }
    file_put_contents($mockIconDir . DIRECTORY_SEPARATOR . 'urbackup.png', 'fake_png_data');

    $dirs = getIconCandidateDirectories(['CUSTOM_ICONS_HOST_DIR' => $mockIconDir]);
    assertTrue(in_array($mockIconDir, $dirs), 'Configured icon directory discovered');

    $resolved = resolveCustomIconsHostDir(['CUSTOM_ICONS_HOST_DIR' => $mockIconDir]);
    assertEqual($resolved, $mockIconDir, 'resolveCustomIconsHostDir returns configured directory');

    $matched = matchLocalCustomIcon('binhex-urbackup', $mockIconDir, '/icons/');
    assertEqual($matched, '/icons/urbackup.png', 'matchLocalCustomIcon matches container to local icon file');
    return true;
});

// ----------------------------------------------------
suite('Homepage settings.yaml Layout Scanner');
// ----------------------------------------------------
test('parseHomepageSettingsLayoutGroups() parses official map-style layouts, options, multi-level nesting, and flow objects', function() {
    // 1. Official map-style layout with all known Homepage layout options & unknown scalar options
    $mapYaml = <<<YAML
layout:
  Media: # primary media section
    style: row
    columns: 4
    rows: 2
    header: true
    icon: mdi-filmstrip
    tab: Main
    initiallyCollapsed: true
    useEqualHeights: true
    fiveColumns: false
    target: _blank
    customOption: 123
  Infrastructure:
    style: column
    Networking:
      header: false
      VPN:
      DNS:
    Storage:
      NAS:
  Bookmarks: { header: false }
  "Quick Links": { style: row, columns: 3 }
YAML;

    $items = parseHomepageSettingsLayoutGroups($mapYaml);
    $names = array_column($items, 'name');
    assertEqual(
        $names,
        ['Media', 'Infrastructure', 'Networking', 'VPN', 'DNS', 'Storage', 'NAS', 'Bookmarks', 'Quick Links'],
        'Extracts map-style groups, 3-level nested groups, and inline flow objects while filtering options'
    );

    $byName = [];
    foreach ($items as $item) {
        $byName[$item['name']] = $item;
    }
    assertEqual($byName['Media']['parent'], null, 'Media is top-level');
    assertEqual($byName['Media']['has_children'], false, 'Media has no child groups');
    assertEqual($byName['Infrastructure']['parent'], null, 'Infrastructure is top-level');
    assertEqual($byName['Infrastructure']['has_children'], true, 'Infrastructure has children');
    assertEqual($byName['Networking']['parent'], 'Infrastructure', 'Networking parent is Infrastructure');
    assertEqual($byName['Networking']['has_children'], true, 'Networking has children');
    assertEqual($byName['VPN']['parent'], 'Networking', 'VPN parent is Networking (3rd level)');
    assertEqual($byName['DNS']['parent'], 'Networking', 'DNS parent is Networking (3rd level)');
    assertEqual($byName['Storage']['parent'], 'Infrastructure', 'Storage parent is Infrastructure');
    assertEqual($byName['NAS']['parent'], 'Storage', 'NAS parent is Storage');
    assertEqual($byName['Bookmarks']['parent'], null, 'Flow-object Bookmarks is top-level');
    assertEqual($byName['Quick Links']['parent'], null, 'Quoted flow-object Quick Links is top-level');
    assertFalse(isset($byName['customOption']), 'Ignores scalar key/value options');
    assertFalse(isset($byName['initiallyCollapsed']), 'Ignores Homepage layout option initiallyCollapsed');
    return true;
});

test('parseHomepageSettingsLayoutGroups() parses list-style, bare list, and mixed layouts with nested subgroups', function() {
    $listYaml = <<<YAML
---
# For configuration options and examples, please see:
# https://gethomepage.dev/configs/settings
statusStyle: "dot"

background:
    image: /images/rain.png
    blur: sm # sm, "", md, xl

layout:
  - NAS:
  - Dockers:
  - Network:
     header: false
     VPN:
     Internet:
  - Status:
     header: false
     Health:
     Monitor:

providers:
  openweathermap: openweathermapapikey
  weatherapi: weatherapiapikey

discovery: true
YAML;

    $items = parseHomepageSettingsLayoutGroups($listYaml);
    $names = array_column($items, 'name');
    assertEqual($names, ['NAS', 'Dockers', 'Network', 'VPN', 'Internet', 'Status', 'Health', 'Monitor'], 'Extracts all 8 groups and subgroups in order');

    $byName = [];
    foreach ($items as $item) {
        $byName[$item['name']] = $item;
    }
    assertEqual($byName['NAS']['parent'], null, 'NAS has no parent');
    assertEqual($byName['Network']['has_children'], true, 'Network marked as having children');
    assertEqual($byName['VPN']['parent'], 'Network', 'VPN parent is Network');
    assertEqual($byName['Internet']['parent'], 'Network', 'Internet parent is Network');
    assertEqual($byName['Status']['has_children'], true, 'Status marked as having children');
    assertEqual($byName['Health']['parent'], 'Status', 'Health parent is Status');
    assertEqual($byName['Monitor']['parent'], 'Status', 'Monitor parent is Status');
    assertFalse(isset($byName['header']), 'Ignores layout option header');
    assertFalse(isset($byName['providers']), 'Stops at next top-level key providers');
    assertFalse(isset($byName['discovery']), 'Ignores top-level discovery key');

    // Bare list items & mixed map parent + list children
    $mixedYaml = <<<YAML
layout:
  - Media
  - "Home: Lab"
  - Quick Tools: { style: row }
  Networking:
    - VPN:
    - Firewall:
YAML;
    $mixedItems = parseHomepageSettingsLayoutGroups($mixedYaml);
    assertEqual(array_column($mixedItems, 'name'), ['Media', 'Home: Lab', 'Quick Tools', 'Networking', 'VPN', 'Firewall'], 'Handles bare list items and mixed map+list nesting');
    assertEqual($mixedItems[4]['parent'], 'Networking', 'List child VPN has map parent Networking');
    assertEqual($mixedItems[5]['parent'], 'Networking', 'List child Firewall has map parent Networking');
    return true;
});

test('parseHomepageSettingsLayoutGroups() handles quoted names, escaped quotes, tabs, CRLF, comments, duplicates, and empty layouts', function() {
    // Escaped quotes, special chars, Unicode, tabs, CRLF, column-0 comments, nested layout:, and duplicates
    $trickyYaml =
        "otherSection:\r\n" .
        "  layout:\r\n" .
        "    FakeGroup:\r\n" .
        "layout:\r\n" .
        "# column-0 comment inside layout block must not break parsing\r\n" .
        "\t\"Home: Lab\":\r\n" .
        "\t\t\"Monitoring #1\":\r\n" .
        "\t'Dev & Staging':\r\n" .
        "\t\"Apps (Prod)\":\r\n" .
        "\t\"My \\\"Core\\\" Apps\":\r\n" .
        "\t'Server''s Tools':\r\n" .
        "\t\"📡 Networking\":\r\n" .
        "\t\"Home: Lab\":\r\n" .
        "...\r\n" .
        "afterDoc:\r\n" .
        "  NotAGroup:\r\n";

    $items = parseHomepageSettingsLayoutGroups($trickyYaml);
    $names = array_column($items, 'name');
    assertEqual(
        $names,
        ['Home: Lab', 'Monitoring #1', 'Dev & Staging', 'Apps (Prod)', 'My "Core" Apps', "Server's Tools", '📡 Networking'],
        'Handles quoted special chars, escaped quotes, Unicode, tabs, CRLF, doc end marker, and deduplication'
    );
    assertEqual($items[1]['parent'], 'Home: Lab', 'Tab-indented child retains parent');
    assertFalse(in_array('FakeGroup', $names, true), 'Ignores indented layout: outside top-level');
    assertFalse(in_array('NotAGroup', $names, true), 'Stops at YAML document end marker ...');

    // Empty / absent layouts
    assertEqual(parseHomepageSettingsLayoutGroups(''), [], 'Empty string returns empty array');
    assertEqual(parseHomepageSettingsLayoutGroups("# just comments\n"), [], 'Comments-only YAML returns empty array');
    assertEqual(parseHomepageSettingsLayoutGroups("title: My Homelab\nbackground: {}\n"), [], 'YAML without layout section returns empty array');
    assertEqual(parseHomepageSettingsLayoutGroups("layout: []\nproviders: {}\n"), [], 'Empty flow list layout: [] returns empty array');
    assertEqual(parseHomepageSettingsLayoutGroups("layout: {}\nproviders: {}\n"), [], 'Empty flow map layout: {} returns empty array');
    assertEqual(parseHomepageSettingsLayoutGroups("layout:\nproviders:\n  weather: key\n"), [], 'Empty layout followed by another top-level key returns empty array');
    return true;
});

test('scanHomepageLayoutGroups(), path fallback priority, and getCombinedGroupSuggestions() handle all discovery sources', function() use ($sandboxDir, $templatesDir) {
    $hpAppDir = $sandboxDir . DIRECTORY_SEPARATOR . 'homepage_appdata';
    $hpConfigDir = $sandboxDir . DIRECTORY_SEPARATOR . 'homepage_svc_dir' . DIRECTORY_SEPARATOR . 'config';
    $overrideDir = $sandboxDir . DIRECTORY_SEPARATOR . 'homepage_override';
    @mkdir($hpAppDir, 0777, true);
    @mkdir($hpConfigDir, 0777, true);
    @mkdir($overrideDir, 0777, true);

    $mountYaml = $hpAppDir . DIRECTORY_SEPARATOR . 'settings.yaml';
    $siblingYaml = dirname($hpConfigDir) . DIRECTORY_SEPARATOR . 'settings.yaml';
    $overrideYaml = $overrideDir . DIRECTORY_SEPARATOR . 'settings.yaml';

    // Include "Media Management" (already in my-sonarr.xml) to verify deduplication in getCombinedGroupSuggestions()
    file_put_contents($mountYaml, "layout:\n  - NAS:\n  - Media Management:\n  - Status:\n    Health:\n");
    file_put_contents($siblingYaml, "layout:\n  - SiblingGroup:\n");
    file_put_contents($overrideYaml, "layout:\n  - OverrideGroup:\n");

    // 1. Auto-discovery via Homepage container /app/config mount, even when HOMEPAGE_SETTINGS_FILE_PATH is at default
    $hpTemplate = $templatesDir . DIRECTORY_SEPARATOR . 'my-homepage.xml';
    $xml = "<?xml version=\"1.0\"?>\n<Container version=\"2\">\n  <Name>homepage</Name>\n  <Repository>ghcr.io/gethomepage/homepage:latest</Repository>\n  <Config Name=\"Config\" Target=\"/app/config\" Default=\"\" Mode=\"rw\" Description=\"\" Type=\"Path\" Display=\"always\" Required=\"false\" Mask=\"false\">{$hpAppDir}</Config>\n</Container>\n";
    file_put_contents($hpTemplate, $xml);

    $defaultPath = getDefaultPluginSettings()['HOMEPAGE_SETTINGS_FILE_PATH'];
    assertEqual($defaultPath, '/mnt/user/appdata/homepage/config/settings.yaml', 'Default HOMEPAGE_SETTINGS_FILE_PATH matches standard path');

    $resolvedFromDefault = resolveHomepageSettingsFilePath([
        'HOMEPAGE_CONTAINER_NAME'     => 'homepage',
        'HOMEPAGE_SETTINGS_FILE_PATH' => $defaultPath,
    ]);
    assertEqual($resolvedFromDefault, $mountYaml, 'Falls back from missing default path to Homepage /app/config mount');

    $scan = scanHomepageLayoutGroups([
        'HOMEPAGE_CONTAINER_NAME'     => 'homepage',
        'HOMEPAGE_SETTINGS_FILE_PATH' => $defaultPath,
    ]);
    assertTrue($scan['success'], 'Scan succeeds via mount fallback');
    assertTrue($scan['found'], 'settings.yaml marked as found');
    assertEqual($scan['groups'], ['NAS', 'Media Management', 'Status', 'Health'], 'Scanned expected layout groups');

    // 2. Combined suggestions deduplicate groups shared with container templates (e.g. Media Management from sonarr)
    $extraTemplate = $templatesDir . DIRECTORY_SEPARATOR . 'my-custom-app.xml';
    file_put_contents($extraTemplate, "<?xml version=\"1.0\"?>\n<Container version=\"2\">\n  <Name>custom-app</Name>\n  <Config Name=\"Group\" Target=\"homepage.group\" Type=\"Label\">Downloads</Config>\n</Container>\n");

    $combined = getCombinedGroupSuggestions([
        'HOMEPAGE_CONTAINER_NAME'     => 'homepage',
        'HOMEPAGE_SETTINGS_FILE_PATH' => $defaultPath,
    ]);
    assertTrue($combined['settings_found'], 'Combined suggestions reports settings_found=true');
    assertEqual(count($combined['layout_groups']), 4, 'Combined suggestions includes 4 layout groups');
    assertTrue(in_array('Downloads', $combined['template_groups'], true), 'template_groups includes template-only group Downloads');
    assertFalse(in_array('Media Management', $combined['template_groups'], true), 'template_groups excludes Media Management already in settings.yaml');
    assertEqual(array_count_values($combined['all_groups'])['Media Management'], 1, 'all_groups has no duplicates');

    // 3. Explicit custom HOMEPAGE_SETTINGS_FILE_PATH overrides container mount
    $explicitScan = scanHomepageLayoutGroups([
        'HOMEPAGE_CONTAINER_NAME'     => 'homepage',
        'HOMEPAGE_SETTINGS_FILE_PATH' => $overrideYaml,
    ]);
    assertTrue($explicitScan['success'], 'Explicit custom path succeeds');
    assertEqual($explicitScan['path'], $overrideYaml, 'Explicit custom path overrides container mount');
    assertEqual($explicitScan['groups'], ['OverrideGroup'], 'Reads groups from explicit custom path');

    // 4. Missing explicit custom path fails closed without falling back
    $missingScan = scanHomepageLayoutGroups([
        'HOMEPAGE_CONTAINER_NAME'     => 'homepage',
        'HOMEPAGE_SETTINGS_FILE_PATH' => $overrideDir . DIRECTORY_SEPARATOR . 'nonexistent.yaml',
    ]);
    assertFalse($missingScan['success'], 'Missing explicit custom file returns success=false');
    assertFalse($missingScan['found'], 'Missing explicit custom file returns found=false');
    assertEqual($missingScan['groups'], [], 'Missing explicit custom file returns empty groups');

    // 5. Fallback via HOMEPAGE_SERVICES_FILE_PATH parent/sibling when no homepage template exists
    @unlink($hpTemplate);
    $svcFallback = resolveHomepageSettingsFilePath([
        'HOMEPAGE_CONTAINER_NAME'     => 'nonexistent-hp-container',
        'HOMEPAGE_SERVICES_FILE_PATH' => $hpConfigDir . DIRECTORY_SEPARATOR . 'services.yaml',
        'HOMEPAGE_SETTINGS_FILE_PATH' => '',
    ]);
    assertEqual($svcFallback, $siblingYaml, 'Discovers settings.yaml in parent/sibling of HOMEPAGE_SERVICES_FILE_PATH');

    @unlink($extraTemplate);
    @unlink($mountYaml);
    @unlink($siblingYaml);
    @unlink($overrideYaml);
    @rmdir($hpAppDir);
    @rmdir($hpConfigDir);
    @rmdir(dirname($hpConfigDir));
    @rmdir($overrideDir);
    return true;
});

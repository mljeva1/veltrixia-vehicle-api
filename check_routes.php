<?php
$routes = json_decode(file_get_contents('/tmp/routes.json'), true);
foreach ($routes as $r) {
    if (preg_match('/login|logout|register|dashboard/', $r['uri'])) {
        $mw = implode(', ', $r['middleware'] ?? []);
        echo $r['method'] . ' ' . $r['uri'] . ' | ' . $mw . PHP_EOL;
    }
}

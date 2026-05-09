<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$enc = $app->make('encrypter');
$cookie = rawurldecode('eyJpdiI6Im42alc1OTA4VWp4TGVQdW9yTmRyd0E9PSIsInZhbHVlIjoiLzgvalZmV0tCMElJWlhqY3ozU3B2ay9HN2N5emZmS1ZRMCtzVno2UnJJRkYzWjNsMk1FU296b0lOdjdDM212ZlFEekNBWW9rblJHNkIxNk5LbkluTUVqMys4UmVIRUFZaGVVd0U1eUZURDFDQTU4bWJpNUdoT3ZvaE9idmVkR2UiLCJtYWMiOiI0NjM5ODhiZTFkMmU2NGNiNDg2MzJkZDE5Y2RkNDk4NWEzZWI2NTY1M2I5Njk5N2E1ODYwMWJiYjI5ZmMxOThjIiwidGFnIjoiIn0=');
try { echo $enc->decryptString($cookie) . PHP_EOL; } catch(Exception $e) { echo 'error: '.$e->getMessage() . PHP_EOL; }

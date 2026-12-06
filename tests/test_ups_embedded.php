<?php
declare(strict_types=1);

// Reproduce a generated Symcon script defining IAHUps without including its source file.
$root = dirname(__DIR__);
$helper = file_get_contents($root.'/IPSAlexaHaussteuerung/resources/helpers/Ups.php');
eval(preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/', '', $helper));
require_once $root.'/RoomsCatalogConfigurator/libs/UpsDataSource.php';
require_once $root.'/RoomsCatalogConfigurator/libs/UpsDataSourceTrait.php';
if (!class_exists('RCCUpsDataSource', false) || !trait_exists('RCCUpsDataSourceTrait', false)) {
    throw new RuntimeException('USV configurator cannot load after an embedded helper.');
}
$installer = file_get_contents($root.'/IPSAlexaHaussteuerung/module.php');
foreach (['KIHouseController.php', 'VoiceIntentRouter.php'] as $name) {
    $script = file_get_contents($root.'/IPSAlexaHaussteuerung/resources/helpers/'.$name);
    if (!str_contains($script, '// IAH_UPS_INSERT') || !str_contains($installer,"'IAH_UPS_INSERT'=>['Ups.php','IAHUps']")) {
        throw new RuntimeException('Missing USV embedding path for '.$name);
    }
}
echo "Embedded USV helper coexists with the configurator.\n";

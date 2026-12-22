<?php
declare(strict_types=1);

/** V3.6.3: permanent SystemConfiguration navigation EDIT->PROD, without migration receipts. */
require __DIR__.'/test_system_configuration_v333.php';

function navCurrentCheck(bool $condition,string $message):void {
    if(!$condition)throw new RuntimeException('Nav V3.6.3: '.$message);
}
function IPS_ObjectExists(int $id):bool {
    return in_array($id,[53544,44390,38806,58379,57001,57002],true);
}
$entry1=[
    'tabKey'=>'licht','roomKey'=>'wohnzimmer','domainKey'=>'licht',
    'title'=>'Beleuchtung','objectId'=>53544,'sortOrder'=>100,
    'aliases'=>['Lichter'],'enabled'=>true,
    'legacyPath'=>'','legacyDefinition'=>null,
];
$entry2=[
    'tabKey'=>'status','roomKey'=>'wohnzimmer','domainKey'=>'licht',
    'title'=>'Lichtstatus','objectId'=>57001,'sortOrder'=>200,
    'aliases'=>[],'enabled'=>true,'legacyPath'=>'','legacyDefinition'=>null,
];
$prod=[
    'var'=>['Token'=>'PRIVATE','Flag'=>true],
    'navigation'=>['schemaVersion'=>1,'mode'=>'active','activatedAt'=>'2026-11-01T00:00:00Z',
        'items'=>['nav1'=>$entry1]]
];
$edit=$prod;
$edit['navigation']['items']['nav2']=$entry2;
IPS_SetScriptContent(501,IAHSystemNavigationEditor::encode($prod));
IPS_SetScriptContent($editId,IAHSystemNavigationEditor::encode($edit));
$prodSource=IPS_GetScriptContent(501);
$roomsSource=IPS_GetScriptContent(502);
$backupSource=IPS_GetScriptContent($backupId);

$module->WriteAttributeString('SystemNavigationMigrationReceipt',''); // deliberately no migration receipt
$form=json_decode($module->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR);
$ui=json_encode($form,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
navCurrentCheck(str_contains($ui,'Navigation & Tabs')
    && str_contains($ui,'IAH_PreviewUnifiedEditPublish')
    && str_contains($ui,'IAH_PublishUnifiedEditSections'),
    'the permanent editor and current unified publish controls must remain');
foreach(['IAH_PreviewSystemNavigationUpdate','IAH_PublishSystemNavigationUpdate',
    'IAH_PreviewSystemNavigationCutover','IAH_CleanupSystemNavigation',
    'IAH_RollbackSystemNavigation','IAH_PreviewRoomsCatalogAutoMigration',
    'IAH_ApplySystemNavigationImport','IAH_ScanSystemConfiguration'] as $retired)
    navCurrentCheck(!str_contains($ui,$retired),'retired control still visible: '.$retired);

ob_start();$module->PublishSystemNavigationUpdate();$blocked=ob_get_clean();
navCurrentCheck(str_contains($blocked,'Bitte eine neue Navigation-Vorschau')
    && IPS_GetScriptContent(501)===$prodSource
    && IPS_GetScriptContent($backupId)===$backupSource,
    'publishing without preview must not create backups or modify PROD');

ob_start();$module->PreviewSystemNavigationUpdate();$preview=ob_get_clean();
navCurrentCheck(str_contains($preview,'VORSCHAU OK'),
    'current preview must work without a migration receipt: '.$preview);
navCurrentCheck(IPS_GetScriptContent(501)===$prodSource
    && IPS_GetScriptContent(502)===$roomsSource,
    'preview must not write to PROD or RoomsCatalog');

// Stale EDIT invalidates a previously approved preview.
$editSource=IPS_GetScriptContent($editId);
IPS_SetScriptContent($editId,$editSource."\n");
ob_start();$module->PublishSystemNavigationUpdate();$stale=ob_get_clean();
navCurrentCheck(str_contains($stale,'seit Vorschau geaendert')
    && IPS_GetScriptContent(501)===$prodSource,
    'stale edited configuration must be rejected before publishing');
IPS_SetScriptContent($editId,$editSource);

ob_start();$module->PreviewSystemNavigationUpdate();$goodPreview=ob_get_clean();
navCurrentCheck(str_contains($goodPreview,'VORSCHAU OK'),'fresh preview must pass');
ob_start();$module->PublishSystemNavigationUpdate();$published=ob_get_clean();
navCurrentCheck(str_contains($published,'nach PROD uebernommen'),
    'previewed navigation must be publishable without old receipt: '.$published);
$actual=require IPS_GetScriptFile(501);
navCurrentCheck(isset($actual['navigation']['items']['nav2'])
    && $actual['navigation']['items']['nav2']['title']==='Lichtstatus'
    && $actual['var']['Token']==='PRIVATE'
    && $actual['var']['Flag']===true
    && IPS_GetScriptContent(502)===$roomsSource,
    'navigation-only publish must preserve other PROD values and RoomsCatalog');
$snapshots=(require IPS_GetScriptFile($backupId))['snapshots'];
$last=end($snapshots);
navCurrentCheck(count($snapshots)>=2
    && $last['sourceScriptId']===501
    && $last['sha256']===hash('sha256',$prodSource)
    && $last['phpSource']===$prodSource,
    'verified SystemConfiguration PROD source must be backed up');

ob_start();$module->PublishSystemNavigationUpdate();$second=ob_get_clean();
navCurrentCheck(str_contains($second,'Bitte eine neue Navigation-Vorschau'),
    'one-time preview must not be reused after publishing');
navCurrentCheck(IPS_GetScriptContent(501)===IAHSystemNavigationEditor::encode($actual),
    'completed publish remains unchanged');

echo "PASS V3.6.3: permanent navigation UI, guarded preview, backup, stale EDIT, no legacy receipt or Roomscatalog changes\n";


// The current configuration form invokes the unified preview/publish path.
// Test actual source changes that leave the rendered change list unchanged.
$edit=$actual;
$edit['navigation']['items']['nav2']['objectId']=57002;
IPS_SetScriptContent($editId,IAHSystemNavigationEditor::encode($edit));
$unifiedProd=IPS_GetScriptContent(501);
$unifiedBackup=IPS_GetScriptContent($backupId);

ob_start();$blocked=json_decode($module->PublishUnifiedEditSections(),true);ob_end_clean();
navCurrentCheck($blocked['ok']===false
    && IPS_GetScriptContent(501)===$unifiedProd
    && IPS_GetScriptContent($backupId)===$unifiedBackup,
    'unified publish must require a preview');

$rows=$module->GetUnifiedEditChanges();
ob_start();$checked=json_decode($module->PreviewUnifiedEditPublish(),true);ob_end_clean();
navCurrentCheck($checked['ok']===true && $checked['counts']['Navigation']===1
    && IPS_GetScriptContent(501)===$unifiedProd
    && IPS_GetScriptContent($backupId)===$unifiedBackup
    && IPS_GetScriptContent(502)===$roomsSource,
    'unified navigation preview must be read-only: '.json_encode($checked));
$edit['navigation']['items']['nav2']['objectId']=53544;
IPS_SetScriptContent($editId,IAHSystemNavigationEditor::encode($edit));
navCurrentCheck($module->GetUnifiedEditChanges()===$rows,
    'fixture must keep the display rows identical after changing the target');
ob_start();$stale=json_decode($module->PublishUnifiedEditSections(),true);ob_end_clean();
navCurrentCheck($stale['ok']===false
    && str_contains($stale['error'],'seit Vorschau')
    && IPS_GetScriptContent(501)===$unifiedProd
    && IPS_GetScriptContent($backupId)===$unifiedBackup,
    'unified preview must reject a changed source even with identical rows');

$edit['navigation']['items']['nav2']['objectId']=57002;
IPS_SetScriptContent($editId,IAHSystemNavigationEditor::encode($edit));
ob_start();$checked=json_decode($module->PreviewUnifiedEditPublish(),true);ob_end_clean();
navCurrentCheck($checked['ok']===true,'fresh unified preview must pass');
ob_start();$done=json_decode($module->PublishUnifiedEditSections(),true);ob_end_clean();
navCurrentCheck($done['ok']===true && $done['completed']===['Navigation'],
    'unified navigation publish must work: '.json_encode($done));
$updated=require IPS_GetScriptFile(501);
navCurrentCheck($updated['navigation']['items']['nav2']['objectId']===57002
    && $updated['var']===$actual['var']
    && IPS_GetScriptContent(502)===$roomsSource,
    'unified publish must update only intended navigation');
$snapshots=(require IPS_GetScriptFile($backupId))['snapshots'];
$last=end($snapshots);
navCurrentCheck(count($snapshots)<=5
    && $last['sha256']===hash('sha256',$unifiedProd)
    && $last['phpSource']===$unifiedProd,
    'unified publish must keep verified backup with maximum five snapshots');
ob_start();$reused=json_decode($module->PublishUnifiedEditSections(),true);ob_end_clean();
navCurrentCheck($reused['ok']===false,'unified preview must not be reusable');

echo "PASS current unified navigation UI: read-only preview, changed target rejection, verified publish, one-time approval, backup and RoomsCatalog protection\n";

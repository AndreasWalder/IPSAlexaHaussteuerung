<?php
declare(strict_types=1);
require_once __DIR__.'/FormLayout118.php';
require_once __DIR__.'/SettingsHelp128.php';

/** All project modules use the same explicit reload button. Report actions
 * update only named, read-only controls without rebuilding the editor. */
trait IAHFormRefresh
{
    private function withFormRefresh(array $form,string $prefix,bool $liveReports=false):array
    {
        $form=IAHFormLayout118::apply($form,$prefix,$prefix==='IJS'&&method_exists($this,'cleanupDone')&&$this->cleanupDone());
        $form['elements']??=[];
        $button=[
            'type'=>'Button','name'=>'IAHRefreshForm','caption'=>'Formular aktualisieren',
            'confirm'=>'Gespeicherte Einstellungen anzeigen? Nicht gespeicherte Eingaben können verloren gehen. Erst Übernehmen, falls nötig.',
            'onClick'=>$prefix.'_RefreshConfigurationForm($id);'
        ];
        // RoomsCatalog already reserves the first row for its guarded reset.
        // Add the refresh next to it, retaining the existing control order.
        if($prefix==='RCC'&&($form['elements'][1]['type']??'')==='RowLayout'
            &&($form['elements'][1]['items'][0]['onClick']??'')==='RCC_ResetAllCheckCaches($id);')
            $form['elements'][1]['items'][]=$button;
        else array_splice($form['elements'],1,0,[$button]);
        $this->expandLongEditorLists($form);
        if($liveReports&&isset($form['actions']))$this->nameLiveReports($form['actions'],'');
        return json_decode(json_encode(AWSettingsHelp128::apply(json_decode(json_encode($form,JSON_THROW_ON_ERROR)), $prefix),JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR);
    }

    /** Native list dialogs are sized by their content. Enlarge nested editable
     * lists without imposing unsupported viewport/modal dimensions. */
    private function expandLongEditorLists(array &$node,bool $editor=false):void
    {
        if($editor&&($node['type']??'')==='List'&&($node['rowCount']??0)>0
            &&(!empty($node['add'])||!empty($node['delete'])
                ||array_filter($node['columns']??[],static fn($column)=>isset($column['edit'])))){
            $count=isset($node['values'])&&is_array($node['values'])?count($node['values']):18;
            $node['rowCount']=max((int)$node['rowCount'],min(26,max(15,$count)));
        }
        foreach($node as $key=>&$value)if(is_array($value)&&$key!=='values'&&$key!=='options')
            $this->expandLongEditorLists($value,$editor||in_array($key,['edit','form','popup'],true));
        unset($value);
    }

    private function nameLiveReports(array &$items,string $path):void
    {
        foreach($items as $index=>&$item){
            if(!is_array($item))continue;
            $key=$path.'_'.$index;$type=$item['type']??'';
            if($type==='ExpansionPanel'&&isset($item['items'])){
                // Do not change the transactional preview controls.
                if(in_array($item['caption']??'',['RoomsCatalog – aktuelle Jalousierückmeldungen','Alte Jalousiesteuerung bereinigen','Abgeschlossene Migration – Sicherungsnachweis'],true))continue;
                $this->nameLiveReports($item['items'],$key);continue;
            }
            if($type==='Label'||($type==='List'&&empty($item['add'])&&empty($item['delete'])&&
                !array_filter($item['columns']??[],static fn($column)=>isset($column['edit'])))){
                $item['name']??='IAHLiveReport'.$key;
            }
        }
        unset($item);
    }

    /** Explicitly chosen by the user or after a structural action. Never applies
     * properties, performs a device action or runs on a timer. */
    public function RefreshConfigurationForm():bool
    {
        if(function_exists('IPS_HasChanges')&&IPS_HasChanges($this->InstanceID)){
            echo 'Es gibt offene Einstellungen. Bitte zuerst Übernehmen.';
            return false;
        }
        return $this->ReloadForm()!==false;
    }

    /** Refresh read-only result fields only. Leave editable controls, panel
     * expansion and the currently visible editor untouched. */
    public function RefreshConfigurationResults():void
    {
        $form=json_decode($this->GetConfigurationForm(),true);
        if(!is_array($form))return;
        $update=function(array $items)use(&$update):void{
            foreach($items as $item){
                $type=$item['type']??'';
                if($type==='ExpansionPanel'&&isset($item['items'])){
                    if(in_array($item['caption']??'',['RoomsCatalog – aktuelle Jalousierückmeldungen','Alte Jalousiesteuerung bereinigen','Abgeschlossene Migration – Sicherungsnachweis'],true))continue;
                    $update($item['items']);continue;
                }
                $name=$item['name']??'';
                if($name==='')continue;
                if($type==='Label')$this->UpdateFormField($name,'caption',(string)($item['caption']??''));
                elseif($type==='List'&&empty($item['add'])&&empty($item['delete'])&&
                    !array_filter($item['columns']??[],static fn($column)=>isset($column['edit'])))
                    $this->UpdateFormField($name,'values',json_encode($item['values']??[],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
            }
        };
        $update($form['actions']??[]);
    }
}

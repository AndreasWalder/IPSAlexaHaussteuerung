<?php
declare(strict_types=1);

trait IAHHouseMemoryTrait
{
    private function houseMemoryRead(): array
    {
        $data=json_decode($this->ReadAttributeString('KIHouseMemory'),true);
        return is_array($data)?$data:IAHHouseMemory::empty();
    }

    /** All read/modify/write operations share a short, per-instance lock. */
    private function houseMemoryEdit(callable $edit): mixed
    {
        $lock='IAH.HouseMemory.'.$this->InstanceID;
        $semaphore=function_exists('IPS_SemaphoreEnter');
        if($semaphore&&!IPS_SemaphoreEnter($lock,100))return null;
        try{
            $old=$this->houseMemoryRead();
            [$new,$result]=$edit($old);
            if($new!==$old)$this->WriteAttributeString('KIHouseMemory',json_encode($new,
                JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
            return $result;
        }finally{if($semaphore)IPS_SemaphoreLeave($lock);}
    }

    private function houseMemoryCatalogId(): int
    {
        $settings=$this->getObjectIDByIdentOrName($this->InstanceID,'iahSettings','Einstellungen');
        if($settings<=0)return 0;
        $ids=$this->systemConfigurationScriptIds($settings);
        $prod=IAHVoiceRuleLiteralReader::read($this->getScriptContent((int)($ids['prod']??0)));
        $configured=(int)($prod['script']['ROOMS_CATALOG']??0);
        return $configured>0?$configured:$this->getObjectIDByIdentOrName($settings,'roomsCatalog','RoomsCatalog');
    }

    private function houseMemorySnapshot(int $catalogId): array
    {
        if($catalogId<=0||$catalogId!==$this->houseMemoryCatalogId())return [];
        if(!function_exists('iah_rc_memory_signature'))require_once __DIR__.'/../resources/helpers/KIHouseController.php';
        $catalog=iah_rc_load_catalog($catalogId);
        $devices=iah_rc_index_catalog($catalog);
        $archive=$this->ReadPropertyInteger('KIArchiveControlId');
        return ['devices'=>$devices,'archive'=>$archive,
            'signature'=>iah_rc_memory_signature($catalog,$devices,$archive,$catalogId)];
    }

    private function houseMemoryFingerprint(int $catalogId): string
    {
        return $this->houseMemorySnapshot($catalogId)['signature']??'';
    }

    /** Timer and manual cleanup. A missing or unreadable PROD catalog invalidates memory. */
    public function RefreshHouseMemory(): void
    {
        $this->houseMemoryRefresh(true);
    }

    private function houseMemoryRefresh(bool $scan): void
    {
        $snapshot=[];
        try{
            $id=$this->houseMemoryCatalogId();
            if($this->ReadPropertyBoolean('KIHouseMemoryEnabled'))$snapshot=$this->houseMemorySnapshot($id);
            $signature=$snapshot['signature']??'';
        }catch(Throwable $e){$id=0;$signature='';}
        $store=$this->houseMemoryEdit(static function(array $old)use($id,$signature):array{
            $current=IAHHouseMemory::reconcile($old,$id,$signature,time());
            return [$current,$current];
        });
        if(!$scan||$snapshot===[]||!is_array($store)||$signature===''||time()<(int)($store['nextScan']??0))return;
        try{
            require_once __DIR__.'/HouseMemoryArchive.php';
            $result=IAHHouseMemoryArchive::scan($snapshot['devices'],$snapshot['archive'],
                (array)($store['insights']??[]),(int)($store['scanCursor']??0),time());
            $this->houseMemoryEdit(static function(array $old)use($id,$signature,$result,$store):array{
                if(($old['catalogId']??0)!==$id||($old['signature']??'')!==$signature
                    ||($old['insights']??[])!==($store['insights']??[])||($old['scanCursor']??0)!==($store['scanCursor']??0)
                    ||($old['nextScan']??0)!==($store['nextScan']??0))return [$old,null];
                $old['insights']=$result['insights'];$old['scanCursor']=$result['cursor'];$old['nextScan']=time()+590;
                return [$old,null];
            });
        }catch(Throwable $ignored){}
    }

    /** Historical, expiring observations; never a source of current device state. */
    public function GetHouseMemoryInsights(int $catalogId,string $signature): string
    {
        if(!$this->ReadPropertyBoolean('KIHouseMemoryEnabled'))return '[]';
        $store=$this->houseMemoryRead();
        if(($store['catalogId']??0)!==$catalogId||($store['signature']??'')!==$signature)return '[]';
        $store=IAHHouseMemory::reconcile($store,$catalogId,$signature,time());
        return json_encode(array_values($store['insights']),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }

    /** Called only by the read-only engine. No values or raw conversations are accepted. */
    public function GetHouseMemoryHint(int $catalogId,string $signature,string $key): string
    {
        if(!$this->ReadPropertyBoolean('KIHouseMemoryEnabled')||$catalogId!==$this->houseMemoryCatalogId())return '{}';
        $hint=$this->houseMemoryEdit(static function(array $old)use($catalogId,$signature,$key):array{
            $store=IAHHouseMemory::reconcile($old,$catalogId,$signature,time());
            return [$store,IAHHouseMemory::hint($store,$key)];
        });
        return json_encode($hint??new stdClass(),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }

    public function RecordHouseMemoryObservation(int $catalogId,string $signature,string $key,string $recipeJson): void
    {
        if(!$this->ReadPropertyBoolean('KIHouseMemoryEnabled')||strlen($recipeJson)>4000)return;
        $recipe=json_decode($recipeJson,true);
        if(json_last_error()!==JSON_ERROR_NONE || ($recipe!==null&&!is_array($recipe)))return;
        $this->houseMemoryEdit(static function(array $old)use($catalogId,$signature,$key,$recipe):array{
            // A request from the old catalog must not resurrect deleted entries.
            if(($old['catalogId']??0)!==$catalogId||($old['signature']??'')!==$signature)return [$old,null];
            $store=IAHHouseMemory::reconcile($old,$catalogId,$signature,time());
            return [IAHHouseMemory::observe($store,$key,$recipe,time()),null];
        });
    }

    /** Exact, explicitly saved correction, never used for a command or a follow-up. */
    public function ResolveHouseMemoryCorrection(int $catalogId,string $question): string
    {
        if(!$this->ReadPropertyBoolean('KIHouseMemoryEnabled')||!IAHHouseMemory::readQuestion($question))return $question;
        $old=$this->houseMemoryRead();
        if(($old['catalogId']??0)!==$catalogId||!isset($old['corrections'][IAHHouseMemory::questionKey($question)]))return $question;
        try{$signature=$this->houseMemoryFingerprint($catalogId);}
        catch(Throwable $e){$signature='';}
        $corrected=$this->houseMemoryEdit(static function(array $old)use($catalogId,$signature,$question):array{
            $store=IAHHouseMemory::reconcile($old,$catalogId,$signature,time());
            return [$store,IAHHouseMemory::correction($store,$question)];
        });
        return is_string($corrected)?$corrected:$question;
    }

    public function SaveHouseMemoryCorrection(string $original,string $corrected): void
    {
        try{
            if(!$this->ReadPropertyBoolean('KIHouseMemoryEnabled'))throw new RuntimeException('Gedächtnis ist deaktiviert.');
            $id=$this->houseMemoryCatalogId();$signature=$this->houseMemoryFingerprint($id);
            if($signature==='')throw new RuntimeException('Produktiver RoomsCatalog nicht verfügbar.');
            $ok=$this->houseMemoryEdit(static function(array $old)use($id,$signature,$original,$corrected):array{
                $store=IAHHouseMemory::reconcile($old,$id,$signature,time());
                return [IAHHouseMemory::correct($store,$original,$corrected,time()),true];
            });
            $this->UpdateFormField('HouseMemoryNotice','caption',$ok?'Korrektur gespeichert (nur lesende Hausfrage).':'Gedächtnis ist beschäftigt.');
        }catch(Throwable $e){$this->UpdateFormField('HouseMemoryNotice','caption',$e->getMessage());}
    }

    public function DeleteHouseMemoryCorrection(string $original): void
    {
        $key=IAHHouseMemory::questionKey($original);
        $this->houseMemoryEdit(static function(array $old)use($key):array{
            unset($old['corrections'][$key]);return [$old,null];
        });
        $this->ShowHouseMemoryStatus();
    }

    public function ClearHouseMemory(): void
    {
        $ok=$this->houseMemoryEdit(static fn(array $old):array=>[IAHHouseMemory::empty(),true]);
        $this->UpdateFormField('HouseMemoryNotice','caption',$ok?'Langzeitgedächtnis geleert.':'Gedächtnis ist beschäftigt.');
        if($ok)$this->UpdateFormField('HouseMemoryDetails','value','');
    }

    public function GetHouseMemoryStatus(): string
    {
        $this->houseMemoryRefresh(false);
        $store=$this->houseMemoryRead();
        $entries=(array)($store['entries']??[]);
        $confirmed=count(array_filter($entries,static fn($e):bool=>(int)($e['hits']??0)>=2));
        return json_encode(['enabled'=>$this->ReadPropertyBoolean('KIHouseMemoryEnabled'),
            'confirmed'=>$confirmed,'candidates'=>count($entries)-$confirmed,
            'corrections'=>array_values((array)($store['corrections']??[])),
            'recipes'=>array_values($entries),'archiveInsights'=>array_values((array)($store['insights']??[]))],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }

    public function ShowHouseMemoryStatus(): void
    {
        $data=json_decode($this->GetHouseMemoryStatus(),true,512,JSON_THROW_ON_ERROR);
        $this->UpdateFormField('HouseMemoryNotice','caption',sprintf(
            '%d bestätigte Abfragewege · %d Lernkandidaten · %d manuelle Korrekturen · %d Archivauffälligkeiten.',
            $data['confirmed'],$data['candidates'],count($data['corrections']),count($data['archiveInsights'])));
        $this->UpdateFormField('HouseMemoryDetails','value',json_encode($data,
            JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    }
}

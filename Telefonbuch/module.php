<?php
class VeiserTelefonbuchVerwaltung extends IPSModuleStrict
{
    public function Create(): void {
        parent::Create();
        $this->RegisterPropertyInteger('AltTelefonbuch', 0);
        $this->RegisterPropertyBoolean('Bearbeitung', false);
        $this->RegisterPropertyInteger('Limit', 20);
        $this->RegisterPropertyString('Ziele', '[]');
        $this->RegisterPropertyString('Kontakte', '[]'); // Migration der Vorversion
        $this->RegisterAttributeString('Daten', '[]');
        $this->RegisterAttributeString('Historie', '[]');
        $this->RegisterAttributeString('Token', '');
        $this->RegisterAttributeBoolean('Initialisiert', false);
        $this->RegisterVariableString('JSON', 'Telefonbuch JSON', '', 10);
        $this->SetVisualizationType(1);
        $this->RegisterVariableString('LetzteNummer', 'Letzte Anrufernummer', '', 30);
        $this->RegisterVariableString('LetzterName', 'Letzter Anrufername', '', 40);
    }
    public function ApplyChanges(): void {
        parent::ApplyChanges();
        $this->SetVisualizationType(version_compare(IPS_GetKernelVersion(),'9.1','>=')?2:1);
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        if (IPS_GetKernelRunlevel() !== KR_READY) return;
        $this->Migration();
    }
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void {
        if ($Message === IPS_KERNELSTARTED) $this->ApplyChanges();
    }
    public function Migration(): void {
        $this->SetVisualizationType(version_compare(IPS_GetKernelVersion(),'9.1','>=')?2:1);
        foreach (['JSON','LetzteNummer','LetzterName'] as $ident) IPS_SetHidden($this->GetIDForIdent($ident), true);
        if (@IPS_GetObjectIDByIdent('Anzeige',$this->InstanceID) !== false) $this->UnregisterVariable('Anzeige');
        try { $this->Hook(true); } catch (Throwable $e) { IPS_LogMessage('VTB', $e->getMessage()); }
        if ($this->ReadAttributeString('Token') === '') $this->WriteAttributeString('Token', bin2hex(random_bytes(32)));
        if (!$this->ReadAttributeBoolean('Initialisiert')) {
            $rows=[];
            foreach ($this->Decode($this->ReadPropertyString('Kontakte')) as $c) {
                foreach (explode(';', $c['Nummern'] ?? '') as $n) if ($this->Key($n)!=='') $rows[]=['id'=>bin2hex(random_bytes(8)), 'name'=>$c['Name'], 'nummer'=>trim($n), 'info'=>''];
            }
            $this->WriteAttributeString('Daten', $this->Encode($rows));
            $this->WriteAttributeBoolean('Initialisiert', true);
        }
        $this->Aktualisieren();
    }
    private function Decode(string $s): array { $v=json_decode($s,true); return is_array($v)?$v:[]; }
    private function Encode($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR); }
    private function Key(string $n): string { return substr(preg_replace('/\D/', '', $n), -7); }
    private function Rows(): array { return $this->Decode($this->ReadAttributeString('Daten')); }
    private function Limit(): int { return max(1,min(200,$this->ReadPropertyInteger('Limit'))); }
    private function Book(array $rows): array {
        $b=[]; $amb=[];
        foreach ($rows as $r) { $k=$this->Key($r['nummer']); if ($k==='') continue; if (isset($b[$k])) $amb[$k]=true; $b[$k]=$r['name']; }
        foreach ($amb as $k=>$v) unset($b[$k]);
        return $b;
    }
    private function Locked(callable $fn) {
        $key='VTB_'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($key,5000)) throw new Exception('Telefonbuch belegt');
        try { return $fn(); } finally { IPS_SemaphoreLeave($key); }
    }
    private function Hook(bool $remove=false): void {
        $ids=IPS_GetInstanceListByModuleID('{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}');
        if (!$ids) return;
        $id=$ids[0]; $path='/hook/veiser-telefonbuch-'.$this->InstanceID;
        $hooks=$this->Decode(IPS_GetProperty($id,'Hooks'));
        $new=array_values(array_filter($hooks,fn($h)=>$h['Hook']!==$path));
        if (!$remove) $new[]=['Hook'=>$path,'TargetID'=>$this->InstanceID];
        if ($hooks!==$new) { IPS_SetProperty($id,'Hooks',$this->Encode($new)); IPS_ApplyChanges($id); }
    }
    public function Destroy(): void { parent::Destroy(); }
    public function Aktualisieren(): void {
        $this->Locked(function(){ $this->Publish(); });
        $this->Push();
    }
    private function View(): array {
        return ['kontakte'=>$this->Rows(),'historie'=>$this->Decode($this->ReadAttributeString('Historie')),'edit'=>$this->ReadPropertyBoolean('Bearbeitung'),'limit'=>$this->Limit(),'error'=>$this->GetBuffer('Error')];
    }
    private function Push(): void { $this->UpdateVisualizationValue($this->Encode($this->View())); }
    public function GetVisualizationTile(): string {
        try { $initial=json_encode($this->View(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR); } catch (Throwable $e) { $initial=json_encode(['kontakte'=>[],'historie'=>[],'edit'=>false,'limit'=>20,'error'=>$e->getMessage()],JSON_HEX_TAG); }
        return str_replace('/*INITIAL*/null',$initial,file_get_contents(__DIR__.'/module.html'));
    }
    private function Publish(): void {
        $this->SetValue('JSON',$this->Encode((object)$this->Book($this->Rows())));
        $this->WriteAttributeString('Historie',$this->Encode(array_slice($this->Decode($this->ReadAttributeString('Historie')),0,$this->Limit())));
    }
    public function NameSuchen(string $nummer): string { return $this->Book($this->Rows())[$this->Key($nummer)] ?? 'Unbekannt'; }
    private function DetectNumber(int $id): string {
        if (!IPS_InstanceExists($id)) return '';
        $cfg=$this->Decode(IPS_GetConfiguration($id));
        // Only explicitly named own-number fields, never authentication usernames.
        foreach (['PhoneNumber','OwnNumber','LocalNumber','TelephoneNumber'] as $key) {
            $v=$cfg[$key]??'';
            if (is_string($v) && preg_match('/^\+?[0-9 ()\/-]{3,}$/D', $v)) return $v;
        }
        return '';
    }
    public function GetConfigurationForm(): string {
        $form=$this->Decode(file_get_contents(__DIR__.'/form.json'));
        foreach ($form['elements'] as &$element) {
            if (($element['name']??'')!=='Ziele') continue;
            $rows=$this->Decode($this->ReadPropertyString('Ziele'));
            foreach ($rows as &$row) {
                $id=(int)($row['ID']??0);
                if (!IPS_InstanceExists($id)) continue;
                if (trim((string)($row['Name']??''))==='') $row['Name']=IPS_GetName($id);
                if (trim((string)($row['Nummer']??''))==='') $row['Nummer']=$this->DetectNumber($id);
            }
            unset($row);
            $element['values']=$rows;
        }
        unset($element);
        return $this->Encode($form);
    }
    public function AnrufSpeichern(string $nummer, int $voipID, bool $freigabe): void {
        $this->Locked(function() use ($nummer,$voipID,$freigabe){
            $name=$this->NameSuchen($nummer); $ziel=IPS_InstanceExists($voipID)?IPS_GetName($voipID):'VoIP '.$voipID; $zielnummer='';
            foreach ($this->Decode($this->ReadPropertyString('Ziele')) as $z) if ((int)$z['ID']===$voipID) { $ziel=trim((string)($z['Name']??'')) ?: $ziel; $zielnummer=trim((string)($z['Nummer']??'')); break; }
            if ($zielnummer==='') $zielnummer=$this->DetectNumber($voipID);
            $h=$this->Decode($this->ReadAttributeString('Historie'));
            array_unshift($h,['zeit'=>date('d.m.Y H:i:s'),'name'=>$name,'nummer'=>$nummer,'ziel'=>$ziel,'zielnummer'=>$zielnummer,'freigabe'=>$freigabe]);
            $this->WriteAttributeString('Historie',$this->Encode(array_slice($h,0,$this->Limit())));
            $this->SetValue('LetzteNummer',$nummer); $this->SetValue('LetzterName',$name);
        });
        $this->Push();
    }
    public function Importieren(): void {
        $id=$this->ReadPropertyInteger('AltTelefonbuch');
        if (!$id || !IPS_VariableExists($id)) throw new Exception('Importquelle auswählen und übernehmen');
        $book=json_decode(GetValue($id),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($book)) throw new Exception('Ungültiges Telefonbuch');
        $this->Locked(function() use ($book){
            $rows=$this->Rows(); $seen=[]; foreach ($rows as $r) $seen[$this->Key($r['nummer'])]=true;
            foreach ($book as $n=>$name) { $k=$this->Key((string)$n); if ($k==='' || isset($seen[$k]) || !is_string($name) || trim($name)==='') continue; $rows[]=['id'=>bin2hex(random_bytes(8)),'name'=>$name,'nummer'=>(string)$n,'info'=>'']; $seen[$k]=true; }
            $this->WriteAttributeString('Daten',$this->Encode($rows)); $this->Publish();
        });
        $this->Push();
    }
    public function RequestAction(string $Ident,mixed $Value): void {
        try {
            $this->SetBuffer('Error','');
            if ($Ident==='GetData' || $Ident==='Refresh') { $this->Aktualisieren(); return; }
            if ($Ident!=='Manage' || !$this->ReadPropertyBoolean('Bearbeitung')) throw new Exception('Bearbeitung gesperrt');
            $p=json_decode((string)$Value,true,512,JSON_THROW_ON_ERROR);
                    $this->Locked(function() use ($p){
                        $rows=$this->Rows(); $id=(string)($p['id']??'');
                        if ($p['action']==='delete') $rows=array_values(array_filter($rows,fn($r)=>$r['id']!==$id));
                        elseif ($p['action']==='save') {
                            $name=trim((string)$p['name']); $nums=array_values(array_unique(array_filter(array_map('trim',explode(';',(string)$p['nummer'])),'strlen'))); $info=trim((string)($p['info']??''));
                            if ($name==='' || !$nums) throw new Exception('Name und Rufnummer erforderlich');
                            $rows=array_values(array_filter($rows,fn($r)=>$r['id']!==$id));
                            $seen=[]; foreach ($rows as $r) $seen[$this->Key($r['nummer'])]=true;
                            foreach ($nums as $n) { $k=$this->Key($n); if ($k==='' || isset($seen[$k])) throw new Exception('Ungültige oder mehrdeutige Rufnummer: '.$n); $seen[$k]=true; $rows[]=['id'=>bin2hex(random_bytes(8)),'name'=>$name,'nummer'=>$n,'info'=>$info]; }
                        } else throw new Exception('Unbekannte Aktion');
                        $this->WriteAttributeString('Daten',$this->Encode($rows)); $this->Publish();
                    });
        } catch (Throwable $e) { $this->SetBuffer('Error',$e->getMessage()); }
        $this->Push();
    }
}

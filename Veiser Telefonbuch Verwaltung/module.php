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
        $this->RegisterAttributeString('HandlerBackup', '{}');
        $this->RegisterPropertyBoolean('Uebernahme', false);
        $this->RegisterPropertyBoolean('Vollbetrieb', false);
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
        try { $this->Migration(); $this->VoIPAnbinden(); $this->SetStatus(102); } catch (Throwable $e) { IPS_LogMessage('VTB', $e->getMessage()); $this->SetBuffer('Error', $e->getMessage()); $this->SetStatus(201); $this->Push(); }
    }
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void {
        if ($Message === IPS_KERNELSTARTED) $this->ApplyChanges();
    }
    public function Migration(): void {
        $this->SetVisualizationType(version_compare(IPS_GetKernelVersion(),'9.1','>=')?2:1);
        foreach (['JSON','LetzteNummer','LetzterName'] as $ident) IPS_SetHidden($this->GetIDForIdent($ident), true);
        $old = @IPS_GetObjectIDByIdent('Anzeige', $this->InstanceID);
        if ($old !== false) IPS_SetHidden($old, true);
        if (!$this->ReadAttributeBoolean('Initialisiert')) {
            $rows=$this->Rows();
            if (!$rows) foreach ($this->Decode($this->ReadPropertyString('Kontakte')) as $c) {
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
    public function Aktualisieren(): void {
        $this->Locked(function(){ $this->Publish(); });
        $this->Push();
    }
    private function View(): array {
        return ['kontakte'=>$this->Rows(),'historie'=>$this->Decode($this->ReadAttributeString('Historie')),'edit'=>$this->ReadPropertyBoolean('Bearbeitung'),'limit'=>$this->Limit(),'error'=>$this->GetBuffer('Error')];
    }
    private function Push(): void { try { $this->UpdateVisualizationValue($this->Encode($this->View())); } catch (Throwable $e) { IPS_LogMessage('VTB', $e->getMessage()); } }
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
    public function VoIPAnbinden(): void {
        $backup=$this->Decode($this->ReadAttributeString('HandlerBackup'));
        $targets=[];
        foreach ($this->Decode($this->ReadPropertyString('Ziele')) as $z) {
            $id=(int)($z['ID']??0); if (!$id || !($z['Erfassung']??true)) continue;
            if (!IPS_InstanceExists($id) || !array_key_exists('HandlerScript',$this->Decode(IPS_GetConfiguration($id)))) throw new Exception('Keine VoIP-Instanz: '.$id);
            $targets[$id]=$z;
        }
        $script=@IPS_GetObjectIDByIdent('VoIPHandler',$this->InstanceID);
        if ($targets && $script===false) {
            $script=IPS_CreateScript(0); IPS_SetParent($script,$this->InstanceID); IPS_SetIdent($script,'VoIPHandler'); IPS_SetName($script,'VoIP Abarbeitung (automatisch)'); IPS_SetHidden($script,true);
        }
        if ($targets) IPS_SetScriptContent($script, '<?php if (($_IPS["SENDER"] ?? "") === "VoIP") { VTB_VoIPEvent('.$this->InstanceID.', json_encode($_IPS)); }');
        foreach ($backup as $id=>$old) {
            if (isset($targets[$id])) continue;
            if (IPS_InstanceExists((int)$id) && (int)IPS_GetProperty((int)$id,'HandlerScript')===$script) {
                IPS_SetProperty((int)$id,'HandlerScript',(int)$old); IPS_ApplyChanges((int)$id);
            }
            unset($backup[$id]); $this->WriteAttributeString('HandlerBackup',$this->Encode($backup));
        }
        foreach ($targets as $id=>$z) {
            $old=(int)IPS_GetProperty($id,'HandlerScript');
            if (!$this->ReadPropertyBoolean('Uebernahme')) {
                if ($old===$script && array_key_exists($id,$backup)) { IPS_SetProperty($id,'HandlerScript',(int)$backup[$id]); IPS_ApplyChanges($id); }
                continue;
            }
            if ($old===$script) continue;
            if (!$this->ReadPropertyBoolean('Uebernahme')) continue;
            if (!array_key_exists($id,$backup) || $backup[$id] !== $old) { $backup[$id]=$old; $this->WriteAttributeString('HandlerBackup',$this->Encode($backup)); }
            if (!IPS_SetProperty($id,'HandlerScript',$script) || !IPS_ApplyChanges($id) || (int)IPS_GetProperty($id,'HandlerScript')!==$script) throw new Exception('VoIP-Anbindung fehlgeschlagen: '.$id);
        }
        $this->SetBuffer('Error', $targets && !$this->ReadPropertyBoolean('Uebernahme') ? 'Anruferfassung wartet auf Zustimmung zur Skriptzuordnung.' : ''); $this->Push();
    }
    public function VoIPEvent(string $payload): void {
        $event=$this->Decode($payload); $id=(int)($event['INSTANCE']??0); $old=(int)($this->Decode($this->ReadAttributeString('HandlerBackup'))[$id]??0);
        $incoming=($event['EVENT']??'')==='Incoming';
        if ($old && (!$this->ReadPropertyBoolean('Uebernahme') || !$this->ReadPropertyBoolean('Vollbetrieb'))) {
            try { if ($incoming) $this->Speichern((string)($event['DATA']??''),$id,false,'Alt-Skript: Freigabe unbekannt'); }
            catch (Throwable $e) { IPS_LogMessage('VTB',$e->getMessage()); }
            finally { IPS_RunScriptEx($old,$event); }
            return;
        }
        if ($incoming) $this->EingehenderAnruf((string)($event['DATA']??''),$id,(int)($event['CONNECTION']??0));
    }
    public function EingehenderAnruf(string $nummer, int $voipID, int $connection): void {
        $z=null; foreach ($this->Decode($this->ReadPropertyString('Ziele')) as $row) if ((int)($row['ID']??0)===$voipID && ($row['Erfassung']??true)) { $z=$row; break; }
        if ($z===null) return;
        $grant=false; $reason='Deaktiviert';
        try {
            $book=$this->Book($this->Rows()); $key=$this->Key($nummer);
            if ($this->ReadPropertyBoolean('Vollbetrieb') && ($z['FreigabeAktiv']??false)) {
                $reason='Abgelehnt'; $var=(int)($z['Freigabe']??0);
                if ($key!=='' && array_key_exists($key,$book)) {
                    if (!IPS_VariableExists($var) || IPS_GetVariable($var)['VariableType']!==0) throw new Exception('Freigabevariable fehlt oder ist nicht Boolean');
                    $lock='VTB_Pulse_'.$var;
                    if (!IPS_SemaphoreEnter($lock,5000)) throw new Exception('Freigabe belegt');
                    try {
                        if (GetValue($var)) throw new Exception('Freigabe bereits aktiv');
                        if (!SetValue($var,true)) throw new Exception('Freigabe konnte nicht gesetzt werden');
                        $grant=true; $reason='Freigegeben';
                        try { IPS_Sleep(max(100,min(5000,(int)($z['Impuls']??1000)))); } finally { SetValue($var,false); }
                    } finally { IPS_SemaphoreLeave($lock); }
                }
            }
        } catch (Throwable $e) { $reason='Fehler: '.$e->getMessage(); IPS_LogMessage('VTB',$reason); }
        finally { try { $this->Speichern($nummer,$voipID,$grant,$reason); } finally { VoIP_Disconnect($voipID,$connection); } }
    }
    public function AnrufSpeichern(string $nummer, int $voipID, bool $freigabe): void { $this->Speichern($nummer,$voipID,$freigabe,''); }
    private function Speichern(string $nummer, int $voipID, bool $freigabe, string $grund): void {
        $this->Locked(function() use ($nummer,$voipID,$freigabe,$grund){
            $name=$this->NameSuchen($nummer); $ziel=IPS_InstanceExists($voipID)?IPS_GetName($voipID):'VoIP '.$voipID; $zielnummer='';
            foreach ($this->Decode($this->ReadPropertyString('Ziele')) as $z) if ((int)$z['ID']===$voipID) { $ziel=trim((string)($z['Name']??'')) ?: $ziel; $zielnummer=trim((string)($z['Nummer']??'')); break; }
            if ($zielnummer==='') $zielnummer=$this->DetectNumber($voipID);
            $h=$this->Decode($this->ReadAttributeString('Historie'));
            array_unshift($h,['zeit'=>date('d.m.Y H:i:s'),'name'=>$name,'nummer'=>$nummer,'ziel'=>$ziel,'zielnummer'=>$zielnummer,'freigabe'=>$freigabe,'grund'=>$grund]);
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

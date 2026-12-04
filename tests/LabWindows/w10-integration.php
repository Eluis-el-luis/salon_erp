<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w10.php';
$stage='identity'; $checks=[]; $milestones=[]; $runtime=null; $privatePin=null; $pinInstalled=false;
$assert=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Assertion: '.$name); } $checks[]=$name; };
$without=static fn(array $s,array $keys):array=>array_diff_key($s,array_fill_keys($keys,true));
try {
    if (file_exists(LabIdentity::ROOT.'/evidence/LAB-W10-0001.json')||file_exists(LabIdentity::ROOT.'/evidence/w10-started.json')) { throw new RuntimeException('Integration replay refused; inspect previous attempt'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW10::tables()); LabW10::historical($observer);
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w10-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $preflight=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w10-preflight.json'),true,512,JSON_THROW_ON_ERROR);
    $assert(LabW10::snapshot($observer)===$prepared['snapshot'],'complete_nonsecret_prepared_baseline_preserved');
    $assert(LabW10::artifactHashes()===$preflight['artifact_hashes'],'W01_W09_evidence_hashes_preserved_at_start');
    [$connection,$session]=labW10Application($runtime); $controller=app(\App\Http\Controllers\VentaController::class);
    $writerId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn(); $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($writerId!==$observerId,'independent_real_observer_PDO');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'no_outer_test_transaction');
    $assert(array_keys(config('database.connections'))===['lab']&&$connection->getPdo()===$runtime&&$connection->getReadPdo()===$runtime,'single_fixed_laravel_connection');
    $blocked=false; try { app('db')->connection('mysql'); } catch (RuntimeException $e) { $blocked=true; } $assert($blocked,'alternative_connection_rejected');
    $assert(!\App\Services\CapturaConsumoService::activa()&&config('salon.shared_services.enabled')===false&&config('salon.shared_services.sql_verified')===false,'H03_H06_and_V2_annulment_not_enabled');
    file_put_contents(LabIdentity::ROOT.'/evidence/w10-started.json',json_encode(['run'=>LabW10::RUN,'writer'=>$writerId,'observer'=>$observerId],JSON_PRETTY_PRINT));
    $stage='ephemeral_real_supervisor_PIN';
    $privatePin=(string)random_int(100000,999999);
    $q=$runtime->prepare('UPDATE users SET pin_seguridad=? WHERE id=10001 AND role=?');
    $q->execute([\Illuminate\Support\Facades\Hash::make($privatePin),'alvaro']); $pinInstalled=true;
    $assert($observer->query('SELECT id FROM users WHERE pin_seguridad IS NOT NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)===[10001],'only_new_supervisor_has_ephemeral_PIN');
    $cancel=static function(int $sale,string $reason)use($controller,$session,&$privatePin):array {
        $session->forget(['success','error','errors']);
        $response=$controller->anular(\Illuminate\Http\Request::create('/ventas/'.$sale.'/anular','POST',['motivo'=>$reason,'pin_supervisor'=>$privatePin],[],[],['HTTP_ACCEPT'=>'application/json']),$sale);
        // Never return/log the Request: it contains the private PIN.
        return ['response_status'=>$response->getStatusCode(),'success'=>$session->get('success'),'error'=>$session->get('error')];
    };
    $assertAnnulled=static function(array $before,array $after,int $sale,string $reason,string $name)use($observer,$assert):array {
        $original=LabW10::rows($before,'sales','id',$sale)[0]; $row=LabW10::row($observer,'sales',$sale); $expected=$original;
        $expected['status']='anulada'; $expected['anulada_at']='2026-12-31 17:00:00'; $expected['anulada_por']=10001; $expected['motivo_anulacion']=$reason; $expected['payload_aprobacion']=null; $expected['updated_at']='2026-12-31 17:00:00';
        $assert($row===$expected,$name.'_only_authorized_status_and_audit_fields_changed');
        $assert(LabW10::rows($after,'sale_details','sale_id',$sale)===LabW10::rows($before,'sale_details','sale_id',$sale),$name.'_original_details_preserved');
        $assert(LabW10::rows($after,'pagos','venta_id',$sale)===LabW10::rows($before,'pagos','venta_id',$sale),$name.'_original_payment_rows_preserved');
        return $row;
    };
    $stage='missing_PIN_negative'; $held=(int)$prepared['cases']['held']['sale']; $before=LabW10::snapshot($observer); $caught=null;
    try { $controller->anular(\Illuminate\Http\Request::create('/ventas/'.$held.'/anular','POST',['motivo'=>LabW10::RUN.' missing supervisor PIN'],[],[],['HTTP_ACCEPT'=>'application/json']),$held); }
    catch (\Illuminate\Validation\ValidationException $e) { $caught=array_keys($e->errors()); }
    $assert($caught===['pin_supervisor'],'real_supervisor_trait_rejects_missing_PIN');
    $assert(LabW10::snapshot($observer)===$before,'missing_PIN_no_business_effects');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'missing_PIN_no_transaction_opened');
    $milestones['missing_PIN']=['validation_fields'=>$caught,'all_nonsecret_rows_unchanged'=>true];
    $stage='no_original_journal_characterization'; $before=LabW10::snapshot($observer);
    $count=app(\App\Services\ContabilidadService::class)->reversarVenta(\App\Models\Venta::findOrFail($held),LabW10::RUN.' direct no-original control');
    $assert($count===0,'real_reversarVenta_without_original_returns_zero_not_rejection');
    $assert(LabW10::snapshot($observer)===$before,'no_original_service_does_not_invent_journals_or_other_rows');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'no_original_service_finishes_level_zero');
    $milestones['no_original']=['service'=>'ContabilidadService::reversarVenta','returned_count'=>$count,'document_state'=>'pendiente_aprobacion','all_nonsecret_rows_unchanged'=>true];
    $stage='held_annulment'; $before=LabW10::snapshot($observer); $heldItem=(int)$prepared['cases']['held']['item']; $reason=LabW10::RUN.' held document without applied effects';
    $response=$cancel($held,$reason); $after=LabW10::snapshot($observer);
    $assert($response['response_status']===302&&$response['success']!==null&&$response['error']===null,'held_real_controller_success_with_real_PIN');
    $heldSale=$assertAnnulled($before,$after,$held,$reason,'held');
    $assert($without($after,['sales'])===$without($before,['sales']),'held_no_physical_payment_accounting_or_other_effects_all_39_tables');
    $assert((int)LabW10::row($observer,'items',$heldItem)['existencia_actual']===5,'held_stock_remains_five_no_fictitious_return');
    $heldLedger=LabW10::rows($after,'stock_ledger_entries','item_id',$heldItem);
    $assert(count($heldLedger)===1&&$heldLedger[0]['origen']==='compra','held_only_real_purchase_ledger_remains');
    $assert(LabW10::rows($after,'pagos','venta_id',$held)===[],'held_payment_payload_never_became_payment_or_refund');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'held_commit_level_zero');
    $milestones['held']=['response'=>$response,'sale'=>$heldSale,'original_sale'=>$prepared['cases']['held']['original_sale'],'ledger'=>$heldLedger,'other_tables_unchanged'=>true];
    $stage='held_second_annulment'; $before=LabW10::snapshot($observer); $response=$cancel($held,LabW10::RUN.' repeated held cancellation');
    $assert($response['success']===null&&str_contains((string)$response['error'],'ya est'),'held_second_annulment_domain_rejection');
    $assert(LabW10::snapshot($observer)===$before,'held_second_annulment_no_duplicate_effects');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'held_second_annulment_level_zero');
    $milestones['held_second_annulment']=$response;
    $stage='applied_with_declared_synthetic_return'; $case=$prepared['cases']['applied']; $sale=(int)$case['sale']; $item=(int)$case['item']; $before=LabW10::snapshot($observer);
    $assert(($case['physical_return_fixture']['declared_physically_returned']??false)===true&&$case['physical_return_fixture']['units']===2&&!$case['physical_return_fixture']['historical_lot_identity_claimed'],'applied_synthetic_physical_declaration_explicit_no_historical_lot_claim');
    $assert((int)LabW10::row($observer,'items',$item)['existencia_actual']===3,'applied_precondition_stock_three');
    $sourceLedger=LabW10::rows($before,'stock_ledger_entries','item_id',$item); $sourceLots=LabW10::rows($before,'lotes','item_id',$item);
    $originals=array_values(array_filter($before['asientos_contables'],static fn($r)=>(int)$r['referencia_id']===$sale&&in_array($r['modulo_origen'],['ventas','inventario'],true)&&!str_starts_with($r['numero_asiento'],'REV-')));
    $assert(count($originals)===2&&count($sourceLedger)===2&&$sourceLedger[1]['origen']==='venta'&&$sourceLedger[1]['valor']==='-40.00','applied_original_sale_ledger_and_two_journals_exist');
    $assert(count($sourceLots)===1&&$sourceLots[0]['cantidad_disponible']==='3.0000'&&$sourceLots[0]['costo_unitario']==='20.000000'&&$sourceLedger[1]['costo_promedio']==='20.000000','applied_one_lot_unchanged_cost_precondition');
    $originalEvidence=[]; foreach ($originals as $entry) { $originalEvidence[]=['entry'=>$entry,'lines'=>LabW05::journal($observer,(int)$entry['id'])]; }
    $reason=LabW10::RUN.' synthetic physical return of two units declared'; $response=$cancel($sale,$reason); $after=LabW10::snapshot($observer);
    $assert($response['response_status']===302&&$response['success']!==null&&$response['error']===null,'applied_real_controller_annulment_success');
    $annulled=$assertAnnulled($before,$after,$sale,$reason,'applied');
    $stock=LabW10::row($observer,'items',$item); $lots=LabW10::rows($after,'lotes','item_id',$item); $ledger=LabW10::rows($after,'stock_ledger_entries','item_id',$item);
    $assert((int)$stock['existencia_actual']===5&&$stock['current_volume']==='0.00'&&$stock['costo_promedio']==='20.000000'&&$stock['precio_c']==='100.00','applied_two_units_restituted_no_price_or_volume_change');
    $expectedLot=$sourceLots[0]; $expectedLot['cantidad_disponible']='5.0000';
    $assert(count($lots)===1&&$lots[0]===$expectedLot,'applied_return_to_existing_only_recent_lot_no_lot_invention');
    $assert(count($ledger)===3&&array_slice($ledger,0,2)===$sourceLedger,'applied_original_ledger_entries_immutable'); $return=$ledger[2];
    $assert($return['origen']==='reversion_venta'&&$return['movimiento']==='entrada'&&$return['referencia_tipo']==='venta'&&(int)$return['referencia_id']===$sale&&$return['cantidad']==='2.0000','applied_documented_return_movement');
    $assert($return['valor']==='40.00'&&$return['costo_unitario']==='20.000000'&&$return['saldo_cantidad']==='5.0000'&&$return['saldo_valor']==='100.00'&&$return['costo_promedio']==='20.000000','applied_current_average_numerically_matches_original_cost_here');
    $assert((int)$return['usuario_id']===10001,'applied_return_actor_matches_authenticated_supervisor');
    $reverseEvidence=[];
    foreach ($originalEvidence as $original) {
        $entry=$original['entry']; $assert(LabW10::row($observer,'asientos_contables',(int)$entry['id'])===$entry&&LabW05::journal($observer,(int)$entry['id'])===$original['lines'],'original_'.$entry['id'].'_header_and_lines_unchanged');
        $matches=array_values(array_filter($after['asientos_contables'],static fn($r)=>$r['numero_asiento']==='REV-'.$entry['numero_asiento']));
        $assert(count($matches)===1&&$matches[0]['modulo_origen']==='ventas'&&(int)$matches[0]['referencia_id']===$sale&&(int)$matches[0]['usuario_id']===10001,'reverse_'.$entry['id'].'_unique_document_and_actor_origin');
        $lines=LabW05::journal($observer,(int)$matches[0]['id']); $expectedLines=array_map(static fn($r)=>['codigo'=>$r['codigo'],'debe'=>$r['haber'],'haber'=>$r['debe']],$original['lines']);
        $assert($lines===$expectedLines,'reverse_'.$entry['id'].'_exact_historical_debit_credit_swap');
        $d=0; $h=0; foreach ($lines as $line) { $d+=(int)round((float)$line['debe']*100); $h+=(int)round((float)$line['haber']*100); } $assert($d===$h,'reverse_'.$entry['id'].'_balanced_exact_cents');
        $reverseEvidence[]=['entry'=>$matches[0],'lines'=>$lines];
    }
    $assert(count($after['asientos_contables'])===count($before['asientos_contables'])+2&&count($after['detalle_asientos'])===count($before['detalle_asientos'])+5,'applied_only_two_complete_mirror_journals');
    $assert($after['pagos']===$before['pagos'],'applied_no_new_refund_row_or_deleted_historical_payment');
    $assert($without($after,['items','lotes','stock_ledger_entries','sales','asientos_contables','detalle_asientos'])===$without($before,['items','lotes','stock_ledger_entries','sales','asientos_contables','detalle_asientos']),'applied_all_unrelated_tables_preserved');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'applied_commit_level_zero');
    $milestones['applied']=['response'=>$response,'declaration'=>$case['physical_return_fixture'],'sale'=>$annulled,'item'=>$stock,'lots'=>$lots,'ledger'=>$ledger,'payments'=>LabW10::rows($after,'pagos','venta_id',$sale),'originals'=>$originalEvidence,'reversals'=>$reverseEvidence];
    $stage='applied_second_annulment'; $before=LabW10::snapshot($observer); $response=$cancel($sale,LabW10::RUN.' repeated applied cancellation');
    $assert($response['success']===null&&str_contains((string)$response['error'],'ya est'),'applied_second_annulment_domain_rejection');
    $assert(LabW10::snapshot($observer)===$before,'applied_second_annulment_no_second_stock_payment_or_accounting_return');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'applied_second_annulment_level_zero'); $milestones['applied_second_annulment']=$response;
    $stage='rollback_after_restitution_and_reversals'; $case=$prepared['cases']['rollback']; $sale=(int)$case['sale']; $item=(int)$case['item']; $before=LabW10::snapshot($observer); $armed=true; $checkpoint=[];
    $assert(($case['physical_return_fixture']['declared_physically_returned']??false)===true,'rollback_physical_return_is_synthetic_declared_fixture');
    $connection->getEventDispatcher()->listen(\Illuminate\Database\Events\TransactionCommitting::class,static function($event)use(&$armed,&$checkpoint,$connection,$runtime,$observer,$before,$sale,$item):void {
        if (!$armed||$event->connection!==$connection||$connection->transactionLevel()!==1) { return; } $armed=false; $writer=LabW10::snapshot($runtime); $journals=[];
        foreach ($writer['asientos_contables'] as $entry) { if (!in_array($entry['id'],array_column($before['asientos_contables'],'id'),true)) { $journals[]=['entry'=>$entry,'lines'=>LabW05::journal($runtime,(int)$entry['id'])]; } }
        $checkpoint=['reached'=>true,'point'=>'outer_committing_after_stock_return_mirror_journals_and_annulled_status','transaction_level'=>$connection->transactionLevel(),'pdo_in_transaction'=>$runtime->inTransaction(),'writer_sale'=>LabW10::row($runtime,'sales',$sale),'writer_item'=>LabW10::row($runtime,'items',$item),'writer_snapshot'=>$writer,'new_journals'=>$journals,'observer_unchanged'=>LabW10::snapshot($observer)===$before];
        throw new \RuntimeException('LAB_W10_POST_RETURN_REVERSAL_SENTINEL');
    });
    $response=$cancel($sale,LabW10::RUN.' rollback synthetic physical return'); $armed=false;
    $assert(($checkpoint['reached']??false)&&$response['success']===null&&$response['error']!==null,'rollback_real_post_write_sentinel_reached_controller_error');
    $assert($checkpoint['transaction_level']===1&&$checkpoint['pdo_in_transaction'],'rollback_failure_before_outer_commit_inside_real_transaction');
    $assert($checkpoint['writer_sale']['status']==='anulada'&&(int)$checkpoint['writer_sale']['anulada_por']===10001,'writer_saw_annulled_sale_and_audit');
    $assert((int)$checkpoint['writer_item']['existencia_actual']===5,'writer_saw_restituted_stock_five');
    $ws=$checkpoint['writer_snapshot']; $lots=LabW10::rows($ws,'lotes','item_id',$item); $ledger=LabW10::rows($ws,'stock_ledger_entries','item_id',$item);
    $assert(count($lots)===1&&$lots[0]['cantidad_disponible']==='5.0000','writer_saw_lot_return');
    $assert(count($ledger)===3&&$ledger[2]['origen']==='reversion_venta'&&$ledger[2]['valor']==='40.00'&&$ledger[2]['saldo_valor']==='100.00','writer_saw_return_ledger_at_cost');
    $assert(count($checkpoint['new_journals'])===2,'writer_saw_both_reverse_journals'); $lineCount=0;
    foreach ($checkpoint['new_journals'] as $reverse) {
        $sourceNumber=substr($reverse['entry']['numero_asiento'],4); $original=array_values(array_filter($before['asientos_contables'],static fn($r)=>$r['numero_asiento']===$sourceNumber))[0];
        $originalLines=LabW05::journal($observer,(int)$original['id']); $expectedLines=array_map(static fn($r)=>['codigo'=>$r['codigo'],'debe'=>$r['haber'],'haber'=>$r['debe']],$originalLines);
        $assert($reverse['lines']===$expectedLines,'writer_'.$reverse['entry']['numero_asiento'].'_exact_balanced_mirror'); $lineCount+=count($reverse['lines']);
    }
    $assert($lineCount===5,'writer_saw_all_five_reverse_accounting_lines');
    $assert($ws['pagos']===$before['pagos'],'writer_preserved_original_payment_without_invented_refund');
    $assert($checkpoint['observer_unchanged'],'observer_did_not_see_uncommitted_restitution_or_reversals');
    $assert(LabW10::snapshot($observer)===$before,'rollback_all_40_nonsecret_table_snapshots_restored');
    $assert(LabW10::snapshot($runtime)===$before,'writer_and_observer_agree_after_rollback');
    $assert(LabW10::row($observer,'sales',$sale)['status']==='pagada'&&(int)LabW10::row($observer,'items',$item)['existencia_actual']===3,'rollback_original_paid_document_and_stock_three_intact');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'rollback_final_level_zero');
    $milestones['rollback']=['declaration'=>$case['physical_return_fixture'],'checkpoint'=>$checkpoint,'response'=>$response,'all_nonsecret_rows_restored'=>true];
    $stage='credential_cleanup'; $runtime->exec('UPDATE users SET pin_seguridad=NULL WHERE id=10001'); $pinInstalled=false; $privatePin=null;
    $assert((int)$observer->query('SELECT COUNT(*) FROM users WHERE pin_seguridad IS NOT NULL')->fetchColumn()===0,'ephemeral_PIN_hash_cleared_all_PIN_values_null');
    $stage='final_preservation'; $final=LabW10::snapshot($observer);
    foreach (array_diff(LabW10::tables(),['items','lotes','stock_ledger_entries','sales','asientos_contables','detalle_asientos']) as $t) { $assert($final[$t]===$prepared['snapshot'][$t],'no_unrelated_changes_'.$t); }
    $assert($final['comisiones_generadas']===[],'commission_guard_real_table_remains_empty_no_commission_policy_created');
    $assert(count($final['sales'])===count($prepared['snapshot']['sales'])&&count($final['pagos'])===count($prepared['snapshot']['pagos']),'no_deleted_or_invented_sale_or_payment');
    $assert(count($final['asientos_contables'])===count($prepared['snapshot']['asientos_contables'])+2&&count($final['stock_ledger_entries'])===count($prepared['snapshot']['stock_ledger_entries'])+1,'only_committed_applied_case_reversal_effects_remain');
    $assert(LabW10::historical($observer),'all_W01_W09_original_values_and_new_PIN_null_preserved');
    $assert(LabW10::artifactHashes()===$preflight['artifact_hashes'],'all_W01_W09_reports_and_evidence_preserved');
    $assert(LabIdentity::verify($runtime,'lab_w01_runtime')['account']==='lab_w01_runtime@127.0.0.1'&&LabIdentity::verify($observer,'lab_w01_observer')['account']==='lab_w01_observer@127.0.0.1','final_SQL_identity_and_exact_grants');
    echo json_encode(['status'=>'passed','run'=>LabW10::RUN,'assertions'=>count($checks),'failed_assertions'=>0,'checks'=>$checks,'connections'=>['writer'=>$writerId,'observer'=>$observerId],'authorization'=>['real_supervisor_trait'=>true,'actor'=>10001,'supervisor_only_PIN_candidate'=>10001,'PIN_value_or_hash_in_evidence'=>false,'ephemeral_PIN_cleared'=>true,'hashing'=>'framework bcrypt default 12 rounds','rate_limiter'=>'real Laravel with isolated ArrayStore'],'milestones'=>$milestones,'final_snapshot'=>$final,'prior_artifact_hashes'=>$preflight['artifact_hashes'],'historical_unchanged'=>true,'transaction_level'=>$connection->transactionLevel(),'http_kernel_exercised'=>false,'H04_B_enabled'=>false,'unexecuted_cases'=>['paid_commission_block_requires_documented_commission_and_payroll_origin','incompatible_applied_state_or_missing_journal_requires_inconsistent_fixture','no_restitution_legacy_has_no_authorized_selector','rendered_services','fractional_V2']],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['status'=>'failed','stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_completed'=>count($checks),'checks'=>$checks,'milestones'=>$milestones];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w10-integration-failure.json',json_encode($safe,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)); echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); $failed=true;
} finally {
    if ($pinInstalled&&$runtime) {
        if ($runtime->inTransaction()) { if (isset($connection)&&$connection->transactionLevel()>0) { $connection->rollBack(0); } else { $runtime->rollBack(); } }
        $q=$runtime->prepare('UPDATE users SET pin_seguridad=NULL WHERE id=?'); $q->execute([10001]);
    }
    $privatePin=null;
}
if ($failed??false) { exit(1); }

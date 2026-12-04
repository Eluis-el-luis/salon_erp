<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w11.php';
use App\Support\InventoryDecimal as D;
$stage='identity'; $checks=[]; $milestones=[]; $runtime=null; $privatePin=null; $pinInstalled=false;
$check=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Characterization assertion: '.$name); } $checks[]=$name; };
$without=static fn(array $s,array $keys):array=>array_diff_key($s,array_fill_keys($keys,true));
$tagCents=static function(array $lots):int {
    $sum=0;
    foreach ($lots as $lot) {
        $product=D::scaled($lot['cantidad_disponible'],4,999999999999)*D::scaled($lot['costo_unitario'],6,999999999999999);
        if ($product%100000000!==0) { throw new RuntimeException('Fixture tag value not exact cents'); }
        $sum+=intdiv($product,100000000);
    } return $sum;
};
try {
    if (file_exists(LabIdentity::ROOT.'/evidence/LAB-W11-0001.json')||file_exists(LabIdentity::ROOT.'/evidence/w11-started.json')) { throw new RuntimeException('Characterization replay refused'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW11::tables()); LabW11::historical($observer);
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w11-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $preflight=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w11-preflight.json'),true,512,JSON_THROW_ON_ERROR);
    $sealedPath=LabIdentity::ROOT.'/evidence/w11-expectations.json'; $plan=json_decode(file_get_contents($sealedPath),true,512,JSON_THROW_ON_ERROR); $planHash=hash_file('sha256',$sealedPath);
    $check($planHash===$prepared['expectations_sha256']&&$planHash===$preflight['expectations_sha256']&&$planHash===hash_file('sha256',__DIR__.'/w11-expectations.json'),'expectations_identical_to_sealed_preparation_and_preflight');
    $check(LabW11::snapshot($observer)===$prepared['snapshot'],'complete_nonsecret_prepared_baseline_preserved');
    $check(LabW11::artifactHashes()===$preflight['artifact_hashes'],'W01_W10_evidence_hashes_preserved');
    [$connection,$session]=labW11Application($runtime,'characterize'); \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-31 18:00:00','America/Managua'));
    $writerId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn(); $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $check($writerId!==$observerId,'independent_real_observer_PDO');
    $check($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'no_outer_test_transaction');
    $check(array_keys(config('database.connections'))===['lab']&&$connection->getPdo()===$runtime&&$connection->getReadPdo()===$runtime,'single_fixed_laravel_connection');
    $blocked=false; try { app('db')->connection('mysql'); } catch (RuntimeException $e) { $blocked=true; } $check($blocked,'alternative_connection_rejected');
    $check(!\App\Services\CapturaConsumoService::activa()&&config('salon.shared_services.enabled')===false&&config('salon.shared_services.sql_verified')===false,'H03_H06_and_V2_annulment_not_enabled');
    $item=(int)$prepared['item']; $sale=(int)$prepared['sale']; $before=LabW11::snapshot($observer); $beforeStock=LabW11::row($observer,'items',$item); $beforeLots=LabW11::rows($before,'lotes','item_id',$item); $beforeLedger=LabW11::rows($before,'stock_ledger_entries','item_id',$item);
    $beforeGL=LabW11::inventoryGL($observer,$prepared['entry_ids_before_cancellation']);
    $check((int)$beforeStock['existencia_actual']===$plan['before_cancellation']['units']&&$beforeStock['costo_promedio']===$plan['before_cancellation']['average'],'before_physical_quantity_and_article_average');
    $check(count($beforeLedger)===3&&array_column($beforeLedger,'valor')===['100.00','-40.00','250.00'],'before_documented_purchase_sale_purchase_ledger');
    $check(D::signed($beforeLedger[2]['saldo_valor'])===$plan['before_cancellation']['ledger_value_cents']&&$beforeGL===$plan['before_cancellation']['inventory_GL_cents'],'before_ledger_and_attributed_GL_both_310');
    $check(LabW11::inventoryGL($observer)-$prepared['global_inventory_GL_baseline_cents']===$beforeGL,'before_global_GL_delta_matches_attributed_entries');
    $check(count($beforeLots)===2&&$beforeLots[0]['cantidad_disponible']==='3.0000'&&$beforeLots[1]['cantidad_disponible']==='5.0000'&&$beforeLots[0]['costo_unitario']==='20.000000'&&$beforeLots[1]['costo_unitario']==='50.000000','before_lots_three_at_twenty_and_five_at_fifty');
    $check($beforeLots[0]['fecha_entrada']==='2026-12-30'&&$beforeLots[1]['fecha_entrada']==='2026-12-31','later_lot_chronology_unambiguous');
    $check($tagCents($beforeLots)===$plan['before_cancellation']['lot_cost_tags_cents'],'before_lot_cost_tags_310_exact_cents');
    $originalSale=LabW11::row($observer,'sales',$sale); $payments=LabW11::rows($before,'pagos','venta_id',$sale); $details=LabW11::rows($before,'sale_details','sale_id',$sale);
    $check($originalSale['status']==='pagada'&&$originalSale['subtotal']==='200.00'&&$originalSale['discount']==='0.00'&&$originalSale['total']==='200.00'&&$originalSale['currency']==='nio'&&(int)$originalSale['cashier_id']===11001,'original_paid_sale_exact_totals_and_actor');
    $check(count($details)===1&&(int)$details[0]['quantity']===2&&$details[0]['unit_price']==='100.00'&&$details[0]['service_id']===null&&$details[0]['stylist_id']===null,'original_two_unit_product_no_service_or_commission');
    $check(count($payments)===1&&$payments[0]['valor_nio']==='200.00'&&$payments[0]['moneda']==='nio'&&$payments[0]['tipo']==='pago','original_single_NIO_payment');
    $originalJournals=$prepared['original_sale_journals']; $cmv=array_values(array_filter($originalJournals,static fn($j)=>str_starts_with($j['entry']['numero_asiento'],'CMV-')))[0];
    $check($cmv['lines']===[['codigo'=>'1.1.4','debe'=>'0.00','haber'=>'40.00'],['codigo'=>'5.1','debe'=>'40.00','haber'=>'0.00']],'historical_COGS_exactly_40_not_repriced_after_purchase');
    $check($plan['physical_return_fixture']['declared_physically_returned']&&$plan['physical_return_fixture']['synthetic_only']&&!$plan['physical_return_fixture']['historical_lot_identity_claimed'],'physical_return_is_explicit_synthetic_fixture_only');
    $beforeEvidence=['utc'=>LabW03::clock(),'expectations_sha256'=>$planHash,'item'=>$beforeStock,'lots'=>$beforeLots,'ledger'=>$beforeLedger,'inventory_GL_cents'=>$beforeGL,'lot_cost_tags_cents'=>$tagCents($beforeLots),'sale'=>$originalSale,'details'=>$details,'payments'=>$payments,'original_journals'=>$originalJournals,'snapshot'=>$before];
    file_put_contents(LabIdentity::ROOT.'/evidence/w11-before-cancellation.json',json_encode($beforeEvidence,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);
    file_put_contents(LabIdentity::ROOT.'/evidence/w11-started.json',json_encode(['run'=>LabW11::RUN,'writer'=>$writerId,'observer'=>$observerId,'expectations_sha256'=>$planHash]));
    $stage='ephemeral_supervisor_PIN'; $privatePin=(string)random_int(100000,999999);
    $q=$runtime->prepare('UPDATE users SET pin_seguridad=? WHERE id=11001 AND role=?'); $q->execute([\Illuminate\Support\Facades\Hash::make($privatePin),'alvaro']); $pinInstalled=true;
    $check($observer->query('SELECT id FROM users WHERE pin_seguridad IS NOT NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)===[11001],'only_new_supervisor_has_ephemeral_real_PIN');
    $stage='real_legacy_cancellation'; $session->forget(['success','error','errors']); $reason=LabW11::RUN.' synthetic return of two units after later purchase';
    $response=app(\App\Http\Controllers\VentaController::class)->anular(\Illuminate\Http\Request::create('/ventas/'.$sale.'/anular','POST',['motivo'=>$reason,'pin_supervisor'=>$privatePin],[],[],['HTTP_ACCEPT'=>'application/json']),$sale);
    $business=['response_status'=>$response->getStatusCode(),'success'=>$session->get('success'),'error'=>$session->get('error')]; $after=LabW11::snapshot($observer); $classification=null; $invariants=[];
    if ($business['success']===null) {
        if (!$business['error']||str_contains($business['error'],'Contacte al administrador')) { throw new RuntimeException('Unexpected execution error; safe state retained'); }
        $check($after===$before,'legitimate_precondition_rejection_has_no_partial_effects');
        $classification='C'; $milestones['blocked']=['reason'=>$business['error'],'snapshot'=>$after];
    } else {
        $check($business['response_status']===302&&$business['error']===null,'real_controller_permitted_legacy_cancellation_with_real_PIN');
        $annulled=LabW11::row($observer,'sales',$sale); $expectedSale=$originalSale; $expectedSale['status']='anulada'; $expectedSale['anulada_at']='2026-12-31 18:00:00'; $expectedSale['anulada_por']=11001; $expectedSale['motivo_anulacion']=$reason; $expectedSale['payload_aprobacion']=null; $expectedSale['updated_at']='2026-12-31 18:00:00';
        $check($annulled===$expectedSale,'original_commercial_document_preserved_with_annulment_audit');
        $stock=LabW11::row($observer,'items',$item); $lots=LabW11::rows($after,'lotes','item_id',$item); $ledger=LabW11::rows($after,'stock_ledger_entries','item_id',$item); $expected=$plan['expected_legacy_after'];
        $check((int)$stock['existencia_actual']===$expected['units']&&$stock['current_volume']==='0.00'&&$stock['precio_c']==='100.00','physical_return_restores_ten_units_without_price_or_volume_change');
        $check(count($lots)===2&&$lots[0]===$beforeLots[0],'first_consumed_lot_not_replenished_by_legacy_path');
        $expectedRecent=$beforeLots[1]; $expectedRecent['cantidad_disponible']='7.0000'; $expectedRecent['updated_at']='2026-12-31 18:00:00';
        $check($lots[1]===$expectedRecent,'most_recent_fifty_cost_lot_receives_two_units_seven_available');
        $check(array_sum(array_map(static fn($r)=>(int)$r['cantidad_disponible'],$lots))===10,'lot_quantities_and_physical_counter_agree');
        $check(count($ledger)===4&&array_slice($ledger,0,3)===$beforeLedger,'three_original_ledger_entries_immutable'); $return=$ledger[3];
        $check($return['origen']==='reversion_venta'&&$return['movimiento']==='entrada'&&$return['referencia_tipo']==='venta'&&(int)$return['referencia_id']===$sale&&$return['cantidad']===$expected['returned_units'],'new_return_ledger_references_original_sale');
        $check($return['costo_unitario']===$expected['return_unit_cost']&&D::signed($return['valor'])===$expected['return_value_cents'],'return_uses_current_38_75_average_and_77_50_value');
        $check($return['saldo_cantidad']==='10.0000'&&D::signed($return['saldo_valor'])===$expected['ledger_value_cents']&&$return['costo_promedio']===$expected['ledger_average'],'ledger_final_ten_units_value_387_50_average_38_75');
        $check($stock['costo_promedio']===$expected['article_average'],'article_and_ledger_average_agree_at_38_75');
        $reversals=[]; $allEntryIds=$prepared['entry_ids_before_cancellation'];
        foreach ($originalJournals as $source) {
            $original=$source['entry']; $check(LabW11::row($observer,'asientos_contables',(int)$original['id'])===$original&&LabW05::journal($observer,(int)$original['id'])===$source['lines'],'original_'.$original['numero_asiento'].'_header_and_lines_preserved');
            $matches=array_values(array_filter($after['asientos_contables'],static fn($r)=>$r['numero_asiento']==='REV-'.$original['numero_asiento']));
            $check(count($matches)===1&&(int)$matches[0]['referencia_id']===$sale&&$matches[0]['modulo_origen']==='ventas'&&(int)$matches[0]['usuario_id']===11001,'unique_inverse_'.$original['numero_asiento'].'_origin_actor');
            $lines=LabW05::journal($observer,(int)$matches[0]['id']); $inverse=array_map(static fn($r)=>['codigo'=>$r['codigo'],'debe'=>$r['haber'],'haber'=>$r['debe']],$source['lines']);
            $check($lines===$inverse,'exact_historical_debit_credit_inverse_'.$original['numero_asiento']);
            $d=0; $h=0; foreach ($lines as $line) { $d+=D::signed($line['debe']); $h+=D::signed($line['haber']); } $check($d===$h,'inverse_'.$original['numero_asiento'].'_balanced_in_integer_cents');
            $reversals[]=['entry'=>$matches[0],'lines'=>$lines]; $allEntryIds[]=(int)$matches[0]['id'];
        }
        $inventoryGL=LabW11::inventoryGL($observer,$allEntryIds); $ledgerValue=D::signed($return['saldo_valor']); $tags=$tagCents($lots);
        $check($inventoryGL===$expected['inventory_GL_cents'],'attributed_inventory_GL_final_350');
        $check(LabW11::inventoryGL($observer)-$prepared['global_inventory_GL_baseline_cents']===$inventoryGL,'global_inventory_GL_delta_confirms_attributed_350');
        $reverseCMV=array_values(array_filter($reversals,static fn($r)=>str_starts_with($r['entry']['numero_asiento'],'REV-CMV-')))[0];
        $check($reverseCMV['lines']===[['codigo'=>'1.1.4','debe'=>'40.00','haber'=>'0.00'],['codigo'=>'5.1','debe'=>'0.00','haber'=>'40.00']],'reverse_CMV_restores_historical_40_not_77_50');
        $difference=$ledgerValue-$inventoryGL; $classification=$difference===0?'A':'B';
        // Explicit economic assertion. Failure is retained and counted, not
        // converted into a green reconciliation by expecting the legacy defect.
        $invariants[]=['name'=>'inventory_kardex_value_equals_inventory_general_ledger','passed'=>$difference===0,'ledger_value_cents'=>$ledgerValue,'inventory_GL_cents'=>$inventoryGL,'difference_cents'=>$difference];
        $check($difference===$expected['ledger_minus_GL_cents'],'observed_difference_matches_unchanged_pre_cancellation_hypothesis_37_50');
        $check(D::signed($return['valor'])-$expected['reverse_CMV_cents']===$difference,'difference_explained_by_return_value_minus_original_COGS_reversal');
        $check($tags===$expected['lot_cost_tags_cents']&&$tags-$ledgerValue===$expected['lot_cost_tags_minus_ledger_cents']&&$tags-$inventoryGL===$expected['lot_cost_tags_minus_GL_cents'],'lot_cost_tags_410_and_both_numeric_differences_recorded');
        $check(LabW11::rows($after,'sale_details','sale_id',$sale)===$details&&$after['pagos']===$before['pagos'],'details_and_historical_payment_preserved_no_refund_row');
        $check(count($after['asientos_contables'])===count($before['asientos_contables'])+2&&count($after['detalle_asientos'])===count($before['detalle_asientos'])+4,'only_two_original_mirror_journals_four_lines_no_adjustment');
        $milestones['applied']=['sale'=>$annulled,'item'=>$stock,'lots'=>$lots,'ledger'=>$ledger,'return'=>$return,'originals'=>$originalJournals,'reversals'=>$reversals,'payments'=>$payments,'attributed_entry_ids'=>$allEntryIds,'ledger_value_cents'=>$ledgerValue,'inventory_GL_cents'=>$inventoryGL,'global_inventory_GL_delta_cents'=>LabW11::inventoryGL($observer)-$prepared['global_inventory_GL_baseline_cents'],'lot_cost_tags_cents'=>$tags,'ledger_minus_GL_cents'=>$difference,'lot_cost_tags_minus_ledger_cents'=>$tags-$ledgerValue,'lot_cost_tags_minus_GL_cents'=>$tags-$inventoryGL,'recent_lot_available_exceeds_original_receipt'=>((float)$lots[1]['cantidad_disponible']>(float)$lots[1]['cantidad_entrada']),'historical_lot_identity_proven'=>false];
    }
    $check($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'operation_finished_level_zero_both_PDO_outside_transaction');
    $stage='credential_cleanup'; $runtime->exec('UPDATE users SET pin_seguridad=NULL WHERE id=11001'); $pinInstalled=false; $privatePin=null;
    $check((int)$observer->query('SELECT COUNT(*) FROM users WHERE pin_seguridad IS NOT NULL')->fetchColumn()===0,'ephemeral_supervisor_PIN_cleared_no_hash_in_evidence');
    $stage='final_preservation'; $final=LabW11::snapshot($observer);
    foreach (array_diff(LabW11::tables(),['items','lotes','stock_ledger_entries','sales','asientos_contables','detalle_asientos']) as $t) { $check($final[$t]===$prepared['snapshot'][$t],'no_unrelated_changes_'.$t); }
    $check(LabW11::historical($observer),'all_W01_W10_rows_and_historical_PIN_null_preserved');
    $check(LabW11::artifactHashes()===$preflight['artifact_hashes'],'all_W01_W10_reports_and_evidence_preserved');
    $check(hash_file('sha256',$sealedPath)===$planHash&&hash_file('sha256',__DIR__.'/w11-expectations.json')===$planHash,'expectations_not_changed_after_observing_result');
    $check(LabIdentity::verify($runtime,'lab_w01_runtime')['account']==='lab_w01_runtime@127.0.0.1'&&LabIdentity::verify($observer,'lab_w01_observer')['account']==='lab_w01_observer@127.0.0.1','final_SQL_identity_and_exact_grants');
    $failedInvariants=array_values(array_filter($invariants,static fn($r)=>!$r['passed'])); $passedInvariants=count($invariants)-count($failedInvariants);
    echo json_encode(['status'=>'characterized','classification'=>$classification,'run'=>LabW11::RUN,'assertions_passed'=>count($checks)+$passedInvariants,'assertions_failed'=>count($failedInvariants),'characterization_assertions_passed'=>count($checks),'characterization_assertions_failed'=>0,'economic_invariants'=>$invariants,'checks'=>$checks,'connections'=>['writer'=>$writerId,'observer'=>$observerId],'expectations_sha256'=>$planHash,'expectations'=>$plan,'before_cancellation'=>$beforeEvidence,'business_response'=>$business,'milestones'=>$milestones,'final_snapshot'=>$final,'prior_artifact_hashes'=>$preflight['artifact_hashes'],'historical_unchanged'=>true,'transaction_level'=>$connection->transactionLevel(),'ephemeral_PIN_cleared'=>true,'correction_performed'=>false,'compensation_journals_created'=>false,'http_kernel_exercised'=>false,'H04_B_enabled'=>false,'finding'=>$classification==='B'?'REAL LEGACY VALUATION DEFECT: return at current moving average diverges from historical COGS mirror in inventory GL. No correction applied.':($classification==='A'?'Reconciliation observed in this scenario.':'Legitimate precondition blocked cancellation; no forced path.')],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['status'=>'execution_error','stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'characterization_assertions_completed'=>count($checks),'checks'=>$checks,'milestones'=>$milestones];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w11-characterization-error.json',json_encode($safe,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)); echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); $failed=true;
} finally {
    if ($pinInstalled&&$runtime) {
        if ($runtime->inTransaction()) { if (isset($connection)&&$connection->transactionLevel()>0) { $connection->rollBack(0); } else { $runtime->rollBack(); } }
        $q=$runtime->prepare('UPDATE users SET pin_seguridad=NULL WHERE id=?'); $q->execute([11001]);
    } $privatePin=null;
}
if ($failed??false) { exit(1); }

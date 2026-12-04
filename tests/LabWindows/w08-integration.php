<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w08.php';
$stage='identity'; $checks=[]; $milestones=[];
$assert=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Assertion: '.$name); } $checks[]=$name; };
$money=static fn($v):string=>number_format((float)$v,2,'.','');
try {
    if (file_exists(LabIdentity::ROOT.'/evidence/LAB-W08-0001.json')||file_exists(LabIdentity::ROOT.'/evidence/w08-started.json')) { throw new RuntimeException('W08 replay refused; inspect previous attempt'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW08::tables()); LabW08::historical($observer);
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w08-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $preflight=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w08-preflight.json'),true,512,JSON_THROW_ON_ERROR);
    $assert(LabW08::snapshot($observer)===$prepared['snapshot'],'complete_prepared_baseline_preserved');
    $assert(LabW08::artifactHashes()===$preflight['artifact_hashes'],'all_previous_evidence_hashes_preserved');
    [$connection]=labW08Application($runtime); $f=$prepared['fixtures']; $quotas=$prepared['quotas']; $service=app(\App\Services\NominaService::class);
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'no_outer_test_transaction');
    $writerId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn(); $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($writerId!==$observerId,'independent_real_observer_pdo');
    $assert(array_keys(config('database.connections'))===['lab']&&$connection->getPdo()===$runtime&&$connection->getReadPdo()===$runtime,'only_fixed_laravel_connection');
    $blocked=false; try { app('db')->connection('mysql'); } catch (RuntimeException $e) { $blocked=true; } $assert($blocked,'alternative_database_rejected');
    $assert(!\App\Services\CapturaConsumoService::activa()&&config('salon.shared_services.enabled')===false&&config('salon.shared_services.sql_verified')===false,'H03_H06_remain_disabled');
    file_put_contents(LabIdentity::ROOT.'/evidence/w08-started.json',json_encode(['run'=>LabW08::RUN,'writer'=>$writerId,'observer'=>$observerId],JSON_PRETTY_PRINT));
    $stage='origins_and_real_paid_fixture';
    foreach (['ordinary'=>70000,'partial'=>120000,'rollback'=>30000] as $label=>$principal) {
        $id=(int)$prepared['origins'][$label]['advance']['id']; $debt=LabW08::debt($observer,$id);
        $assert($debt['principal_cents']===$principal&&$debt['asset_debit_cents']===$principal,$label.'_real_advance_principal_and_asset_origin');
        $assert($debt['scheduled_cents']===$principal&&$debt['advance']===$prepared['origins'][$label]['advance'],$label.'_explicit_schedule_matches_immutable_advance');
        $assert($prepared['origins'][$label]['controller_status']===200&&$prepared['origins'][$label]['entry']['modulo_origen']==='adelantos'&&(int)$prepared['origins'][$label]['entry']['referencia_id']===$id,$label.'_real_controller_document_journal_trace');
        $milestones['initial_debt'][$label]=$debt;
    }
    $paid=LabW08::row($observer,'adelanto_cuotas',(int)$quotas['ordinary']['paid']);
    $assert($paid['estado']==='pagada'&&$paid['monto_pagado']==='100.00'&&$paid['fecha_pago']==='2026-12-31','paid_quota_created_by_real_prior_payroll');
    $assert($milestones['initial_debt']['ordinary']['recovered_cents']===10000&&$milestones['initial_debt']['ordinary']['remaining_cents']===60000,'prior_recovery_100_and_debt_600_reconciled');
    $priorRun=LabW08::row($observer,'payroll_runs',(int)$prepared['paid_fixture_run']);
    $assert($priorRun['periodo_inicio']==='2026-12-01'&&$priorRun['periodo_fin']==='2026-12-15'&&$priorRun['total_deducciones']==='170.00'&&$priorRun['total_neto']==='830.00','prior_period_contiguous_paid_fixture_totals');
    $stage='selection_and_cap_preview'; $before=LabW08::snapshot($observer);
    $ordinaryInput=LabW08::payroll((int)$f['employees']['ordinary']['employee']); $partialInput=LabW08::payroll((int)$f['employees']['partial']['employee']);
    $ordinaryPreview=$service->previsualizar($ordinaryInput); $partialPreview=$service->previsualizar($partialInput);
    $o=$ordinaryPreview['colillas'][0]; $p=$partialPreview['colillas'][0];
    $assert($o['amortizaciones']===[(int)$quotas['ordinary']['current']=>200.0],'only_own_current_quota_selected');
    foreach (['old','paid','future'] as $label) { $assert(!array_key_exists((int)$quotas['ordinary'][$label],$o['amortizaciones']),$label.'_quota_not_selected'); }
    $assert(!array_key_exists((int)$quotas['rollback']['current'],$o['amortizaciones'])&&!array_key_exists((int)$quotas['partial']['current'],$o['amortizaciones']),'other_employee_quotas_not_selected');
    $assert(array_map($money,$ordinaryPreview['totales'])===['ingresos'=>'1000.00','deducciones'=>'270.00','neto'=>'730.00'],'ordinary_preview_1000_minus_70_minus_200');
    $assert($p['amortizaciones']===[(int)$quotas['partial']['current']=>930.0],'partial_preview_cap_930_after_statutory_deduction');
    $assert(array_map($money,$partialPreview['totales'])===['ingresos'=>'1000.00','deducciones'=>'1000.00','neto'=>'0.00'],'partial_preview_no_negative_net');
    $assert(array_column($p['lineas'],'codigo')===['ADELANTOS','INSS','SAL_BASE'],'H11_advance_displayed_first_but_calculated_last');
    $assert(LabW08::snapshot($observer)===$before,'previews_do_not_update_quotas_or_other_tables');
    $milestones['preview']=['ordinary'=>['input'=>$ordinaryInput,'totals'=>$ordinaryPreview['totales'],'lines'=>$o['lineas'],'amortizations'=>$o['amortizaciones']],'partial'=>['input'=>$partialInput,'totals'=>$partialPreview['totales'],'lines'=>$p['lineas'],'amortizations'=>$p['amortizaciones']],'paid_filter_limit'=>'Paid fixture also precedes period start; exclusion is not an isolated test of status predicate','all_tables_unchanged'=>true];
    $stage='post_quota_and_journal_rollback'; $before=LabW08::snapshot($observer); $armed=true; $checkpoint=[]; $rollbackQuota=(int)$quotas['rollback']['current'];
    $connection->getEventDispatcher()->listen(\Illuminate\Database\Events\TransactionCommitting::class,static function($event)use(&$armed,&$checkpoint,$connection,$runtime,$observer,$before,$rollbackQuota):void {
        if (!$armed||$event->connection!==$connection||$connection->transactionLevel()!==1) { return; }
        $armed=false; $writer=LabW08::snapshot($runtime); $journals=[];
        foreach ($writer['asientos_contables'] as $entry) {
            if (!in_array($entry['id'],array_column($before['asientos_contables'],'id'),true)) { $journals[]=['entry'=>$entry,'lines'=>LabW05::journal($runtime,(int)$entry['id'])]; }
        }
        $newSlips=array_values(array_filter($writer['salary_slips'],static fn($r)=>!in_array($r['id'],array_column($before['salary_slips'],'id'),true)));
        $checkpoint=['reached'=>true,'point'=>'outer_committing_after_quota_paid_and_complete_NOM','transaction_level'=>$connection->transactionLevel(),'pdo_in_transaction'=>$runtime->inTransaction(),'writer_quota'=>LabW08::row($runtime,'adelanto_cuotas',$rollbackQuota),'writer_snapshot'=>$writer,'new_slips'=>$newSlips,'journals'=>$journals,'observer_unchanged'=>LabW08::snapshot($observer)===$before];
        throw new \RuntimeException('LAB_W08_POST_QUOTA_COLILLA_ASIENTO_SENTINEL');
    });
    $caught=false;
    try { $service->procesar(LabW08::payroll((int)$f['employees']['rollback']['employee'])); }
    catch (\RuntimeException $e) { $caught=$e->getMessage()==='LAB_W08_POST_QUOTA_COLILLA_ASIENTO_SENTINEL'; }
    finally { $armed=false; }
    $assert($caught&&($checkpoint['reached']??false),'post_write_sentinel_reached_and_propagated');
    $assert($checkpoint['transaction_level']===1&&$checkpoint['pdo_in_transaction'],'rollback_failure_before_outer_commit_inside_transaction');
    $assert($checkpoint['writer_quota']['monto_pagado']==='300.00'&&$checkpoint['writer_quota']['estado']==='pagada'&&$checkpoint['writer_quota']['fecha_pago']==='2026-12-31','writer_saw_actual_quota_update_300');
    $assert(count($checkpoint['new_slips'])===1&&$checkpoint['new_slips'][0]['estado']==='pagada'&&$checkpoint['new_slips'][0]['neto_pagar']==='630.00','writer_saw_paid_slip_net_630');
    $failedSlip=(int)$checkpoint['new_slips'][0]['id']; $writerDetails=LabW08::rows($checkpoint['writer_snapshot'],'salary_slip_details','salary_slip_id',$failedSlip);
    $assert(count($writerDetails)===3&&$writerDetails[0]['codigo']==='ADELANTOS'&&$writerDetails[0]['monto']==='300.00'&&(int)$writerDetails[0]['referencia_id']===$rollbackQuota,'writer_saw_recovery_detail_referencing_quota');
    $assert(count($checkpoint['journals'])===1&&$checkpoint['journals'][0]['lines']===[['codigo'=>'1.1.1','debe'=>'0.00','haber'=>'630.00'],['codigo'=>'1.1.6','debe'=>'0.00','haber'=>'300.00'],['codigo'=>'2.1.5','debe'=>'0.00','haber'=>'70.00'],['codigo'=>'6.7','debe'=>'1000.00','haber'=>'0.00']],'writer_saw_four_complete_balanced_payroll_lines');
    $assert($checkpoint['observer_unchanged'],'observer_did_not_see_uncommitted_quota_or_payroll');
    $assert(LabW08::snapshot($observer)===$before,'rollback_all_39_table_snapshots_restored');
    $assert(LabW08::snapshot($runtime)===$before,'rollback_writer_and_observer_agree');
    $quota=LabW08::row($observer,'adelanto_cuotas',$rollbackQuota);
    $assert($quota['monto_pagado']==='0.00'&&$quota['estado']==='pendiente'&&$quota['fecha_pago']===null,'rollback_original_quota_remainder_300_restored');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'rollback_final_level_zero');
    $milestones['rollback']=['checkpoint'=>$checkpoint,'all_rows_restored'=>true,'quota_after'=>$quota];
    $payrollCheck=static function(int $runId,int $employee,int $quotaId,string $recovery,string $net,array $before)use($observer,$connection,$runtime,$assert):array {
        $s=LabW08::snapshot($observer); $run=LabW08::row($observer,'payroll_runs',$runId); $prefix='run_'.$runId.'_';
        $slips=LabW08::rows($s,'salary_slips','payroll_run_id',$runId);
        $assert(count($slips)===1&&$run['estado']==='contabilizada'&&$run['metodo_pago']==='efectivo'&&(int)$run['creado_por']===8001,$prefix.'one_committed_run_and_slip'); $slip=$slips[0];
        $assert((int)$slip['employee_id']===$employee&&$slip['estado']==='pagada'&&$slip['periodo_inicio']==='2026-12-16'&&$slip['periodo_fin']==='2026-12-31',$prefix.'employee_dates_and_paid_state');
        $deduction=number_format(70+(float)$recovery,2,'.','');
        $assert($slip['total_ingresos']==='1000.00'&&$slip['total_deducciones']===$deduction&&$slip['neto_pagar']===$net&&$run['total_neto']===$net,$prefix.'exact_income_deductions_net');
        $lines=LabW08::rows($s,'salary_slip_details','salary_slip_id',(int)$slip['id']);
        $assert(count($lines)===3&&array_column($lines,'codigo')===['ADELANTOS','INSS','SAL_BASE']&&array_column($lines,'monto')===[$recovery,'70.00','1000.00'],$prefix.'three_exact_concepts_in_display_order');
        $assert($lines[0]['fuente']==='adelantos'&&(int)$lines[0]['referencia_id']===$quotaId,$prefix.'recovery_reference_to_real_quota');
        $reconciled=\App\Services\ConciliacionNomina::resumir($lines,$slip);
        $assert($reconciled['adelantos']===(int)round((float)$recovery*100)&&$reconciled['retenciones']===7000&&$reconciled['neto']===(int)round((float)$net*100),$prefix.'H08_persisted_concept_reconciliation');
        $entry=LabW08::row($observer,'asientos_contables',(int)$slip['asiento_contable_id']); $journal=LabW05::journal($observer,(int)$entry['id']);
        $expected=[['codigo'=>'1.1.6','debe'=>'0.00','haber'=>$recovery],['codigo'=>'2.1.5','debe'=>'0.00','haber'=>'70.00'],['codigo'=>'6.7','debe'=>'1000.00','haber'=>'0.00']];
        if ($net!=='0.00') { array_unshift($expected,['codigo'=>'1.1.1','debe'=>'0.00','haber'=>$net]); }
        $assert($entry['numero_asiento']==='NOM-'.str_pad((string)$slip['id'],6,'0',STR_PAD_LEFT)&&$entry['modulo_origen']==='nomina'&&(int)$entry['referencia_id']===(int)$slip['id']&&(int)$entry['usuario_id']===8001,$prefix.'document_journal_origin');
        $assert($journal===$expected,$prefix.'exact_existing_accounts_and_amounts');
        $d=0; $h=0; foreach ($journal as $line) { $d+=(int)round((float)$line['debe']*100); $h+=(int)round((float)$line['haber']*100); } $assert($d===100000&&$h===100000,$prefix.'balanced_exact_cents');
        $assert(count($s['asientos_contables'])===count($before['asientos_contables'])+1&&count($s['detalle_asientos'])===count($before['detalle_asientos'])+count($expected),$prefix.'only_one_complete_new_journal');
        $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),$prefix.'committed_level_zero');
        return ['run'=>$run,'slip'=>$slip,'concepts'=>$lines,'reconciliation_cents'=>$reconciled,'entry'=>$entry,'journal'=>$journal];
    };
    $stage='ordinary_current_quota'; $before=LabW08::snapshot($observer);
    $run=$service->procesar($ordinaryInput); $ordinary=$payrollCheck((int)$run->id,(int)$f['employees']['ordinary']['employee'],(int)$quotas['ordinary']['current'],'200.00','730.00',$before);
    $quota=LabW08::row($observer,'adelanto_cuotas',(int)$quotas['ordinary']['current']);
    $assert($quota['monto']==='200.00'&&$quota['monto_pagado']==='200.00'&&$quota['estado']==='pagada'&&$quota['fecha_pago']==='2026-12-31','current_quota_fully_recovered_200_zero_remainder');
    foreach ($before['adelanto_cuotas'] as $original) { if ((int)$original['id']===(int)$quota['id']) { continue; } $assert(LabW08::row($observer,'adelanto_cuotas',(int)$original['id'])===$original,'ordinary_did_not_touch_other_quota_'.$original['id']); }
    $debt=LabW08::debt($observer,(int)$prepared['origins']['ordinary']['advance']['id']);
    $assert($debt['paid_cents']===30000&&$debt['remaining_cents']===40000&&$debt['asset_balance_cents']===40000,'ordinary_principal_700_recovered_300_remaining_400');
    $milestones['ordinary']=$ordinary+['quota'=>$quota,'debt'=>$debt];
    $stage='ordinary_retry'; $before=LabW08::snapshot($observer); $caught=null;
    try { $service->procesar($ordinaryInput); } catch (\Exception $e) { $caught=$e; }
    $assert($caught!==null&&str_contains($caught->getMessage(),'cobertura ordinaria activa'),'ordinary_retry_H07_rejected');
    $assert(LabW08::snapshot($observer)===$before,'ordinary_retry_no_second_recovery_any_table');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'ordinary_retry_level_zero');
    $milestones['ordinary_retry']=['message'=>$caught->getMessage(),'all_tables_unchanged'=>true];
    $stage='partial_recovery_cap'; $before=LabW08::snapshot($observer);
    $run=$service->procesar($partialInput); $partial=$payrollCheck((int)$run->id,(int)$f['employees']['partial']['employee'],(int)$quotas['partial']['current'],'930.00','0.00',$before);
    $quota=LabW08::row($observer,'adelanto_cuotas',(int)$quotas['partial']['current']);
    $assert($quota['monto']==='1200.00'&&$quota['monto_pagado']==='930.00'&&$quota['estado']==='parcial'&&$quota['fecha_pago']==='2026-12-31','partial_quota_recovery_930_remaining_270');
    $assert((int)round((float)$quota['monto_pagado']*100)===100000-7000,'recovery_does_not_exceed_available_after_INSS');
    foreach ($before['adelanto_cuotas'] as $original) { if ((int)$original['id']===(int)$quota['id']) { continue; } $assert(LabW08::row($observer,'adelanto_cuotas',(int)$original['id'])===$original,'partial_did_not_touch_other_quota_'.$original['id']); }
    $debt=LabW08::debt($observer,(int)$prepared['origins']['partial']['advance']['id']);
    $assert($debt['remaining_cents']===27000&&$debt['asset_balance_cents']===27000,'partial_quota_remainder_matches_accounting_asset');
    $milestones['partial']=$partial+['quota'=>$quota,'debt'=>$debt];
    $stage='partial_retry'; $before=LabW08::snapshot($observer); $caught=null;
    try { $service->procesar($partialInput); } catch (\Exception $e) { $caught=$e; }
    $assert($caught!==null&&str_contains($caught->getMessage(),'cobertura ordinaria activa'),'partial_retry_H07_rejected');
    $assert(LabW08::snapshot($observer)===$before,'partial_retry_does_not_recover_remaining_270_again');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'partial_retry_level_zero');
    $milestones['partial_retry']=['message'=>$caught->getMessage(),'all_tables_unchanged'=>true];
    $stage='final_preservation_and_balances'; $final=LabW08::snapshot($observer);
    foreach (array_diff(LabW08::tables(),['payroll_runs','salary_slips','salary_slip_details','asientos_contables','detalle_asientos','adelanto_cuotas']) as $t) { $assert($final[$t]===$prepared['snapshot'][$t],'no_unrelated_changes_'.$t); }
    $assert($final['advances']===$prepared['snapshot']['advances']&&count($final['advances'])===3&&array_column($final['advances'],'type')===['debe','debe','debe'],'legacy_advance_rows_immutable_no_fabricated_haber');
    $assert(LabW08::row($observer,'adelanto_cuotas',(int)$quotas['ordinary']['old'])===$prepared['snapshot']['adelanto_cuotas'][0],'old_pending_quota_still_unrecovered');
    $assert(LabW08::row($observer,'adelanto_cuotas',(int)$quotas['ordinary']['paid'])===$prepared['paid_fixture_quota'],'previously_paid_quota_not_recovered_twice');
    $remaining=0; $balances=[];
    foreach ($prepared['origins'] as $label=>$origin) { $balances[$label]=LabW08::debt($observer,(int)$origin['advance']['id']); $remaining+=$balances[$label]['remaining_cents']; }
    $assert($remaining===97000,'three_advances_total_outstanding_970');
    $q=$observer->query("SELECT SUM(d.debe-d.haber) FROM detalle_asientos d JOIN cuentas_contables c ON c.id=d.cuenta_id WHERE c.codigo='1.1.6'");
    $assert(\App\Support\InventoryDecimal::scaled($q->fetchColumn())===97000,'independent_SQL_asset_1_1_6_balance_970');
    $assert(count($final['payroll_runs'])===count($prepared['snapshot']['payroll_runs'])+2&&count($final['salary_slips'])===count($prepared['snapshot']['salary_slips'])+2,'only_two_new_confirmed_payrolls_after_preparation');
    $assert(LabW08::historical($observer),'all_W01_W07_rows_preserved');
    $assert(LabW08::artifactHashes()===$preflight['artifact_hashes'],'all_W01_W07_artifacts_and_reports_preserved');
    $assert(LabIdentity::verify($runtime,'lab_w01_runtime')['account']==='lab_w01_runtime@127.0.0.1'&&LabIdentity::verify($observer,'lab_w01_observer')['account']==='lab_w01_observer@127.0.0.1','final_SQL_identity_and_exact_grants');
    echo json_encode(['status'=>'passed','run'=>LabW08::RUN,'assertions'=>count($checks),'failed_assertions'=>0,'checks'=>$checks,'connections'=>['writer'=>$writerId,'observer'=>$observerId],'technical_defaults'=>config('salon.nomina'),'milestones'=>$milestones,'final_balances'=>$balances,'final_snapshot'=>$final,'prior_artifact_hashes'=>$preflight['artifact_hashes'],'historical_unchanged'=>true,'transaction_level'=>$connection->transactionLevel(),'http_kernel_exercised'=>false,'arrears_recovery_enabled'=>false,'loan_business_annulment_tested'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['status'=>'failed','stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_completed'=>count($checks),'checks'=>$checks,'milestones'=>$milestones];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w08-integration-failure.json',json_encode($safe,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)); echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}

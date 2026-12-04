<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w07.php';
$stage='identity'; $checks=[]; $milestones=[];
$assert=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Assertion: '.$name); } $checks[]=$name; };
$money=static fn($v):string=>number_format((float)$v,2,'.','');
try {
    if (file_exists(LabIdentity::ROOT.'/evidence/LAB-W07-0001.json')||file_exists(LabIdentity::ROOT.'/evidence/w07-started.json')) { throw new RuntimeException('W07 replay refused; inspect attempt before continuation'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW07::tables()); LabW07::historical($observer);
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w07-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $preflight=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w07-preflight.json'),true,512,JSON_THROW_ON_ERROR);
    $assert(LabW07::snapshot($observer)===$prepared['snapshot'],'complete_prepared_baseline_preserved');
    $assert(LabW07::artifactHashes()===$preflight['artifact_hashes'],'all_previous_artifact_hashes_preserved_at_start');
    [$connection]=labW07Application($runtime); $fixtures=$prepared['fixtures'];
    $service=app(\App\Services\NominaService::class);
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'no_outer_test_transaction');
    $writerId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn(); $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($writerId!==$observerId,'independent_real_observer_pdo');
    $assert(array_keys(config('database.connections'))===['lab']&&$connection->getPdo()===$runtime&&$connection->getReadPdo()===$runtime,'single_fixed_laravel_pdo');
    $blocked=false; try { app('db')->connection('mysql'); } catch (RuntimeException $e) { $blocked=true; } $assert($blocked,'alternative_database_rejected');
    $assert(!\App\Services\CapturaConsumoService::activa()&&config('salon.shared_services.enabled')===false&&config('salon.shared_services.sql_verified')===false,'h03_h06_gates_remain_closed');
    file_put_contents(LabIdentity::ROOT.'/evidence/w07-started.json',json_encode(['writer'=>$writerId,'observer'=>$observerId,'run'=>LabW07::RUN],JSON_PRETTY_PRINT));
    $data=static fn(int $employee):array=>['periodo_inicio'=>'2026-12-01','periodo_fin'=>'2026-12-31','metodo_pago'=>'efectivo','tipo_nomina'=>'ordinaria','empleado_ids'=>[$employee]];
    $project=static fn(array $lines):array=>array_map(static fn($r)=>['tipo'=>$r['tipo'],'codigo'=>$r['codigo'],'fuente'=>$r['fuente'],'monto'=>number_format((float)$r['monto'],2,'.',''),'orden'=>(int)$r['orden'],'referencia_id'=>$r['referencia_id']??null],$lines);
    $stage='preview_and_H11_order'; $before=LabW07::snapshot($observer); $positive=$data((int)$fixtures['employees']['ordinary']);
    $reversed=$service->previsualizar($positive);
    $standard=$service->previsualizar($positive+['estructura_id'=>(int)$fixtures['structures']['standard']]);
    $r=$reversed['colillas'][0]; $s=$standard['colillas'][0];
    $assert($reversed['corrida']===null&&$standard['corrida']===null,'preview_returns_virtual_documents');
    $assert(array_map($money,$reversed['totales'])===['ingresos'=>'1000.00','deducciones'=>'70.00','neto'=>'930.00'],'preview_exact_income_deduction_net');
    $assert($reversed['totales']===$standard['totales'],'H11_same_totals_despite_visual_order');
    $assert(array_column($r['lineas'],'codigo')===['INSS','SAL_BASE']&&array_column($s['lineas'],'codigo')===['SAL_BASE','INSS'],'H11_presentation_order_preserved');
    $assert($money($r['lineas'][0]['monto'])==='70.00','H11_INSS_computed_after_base_despite_first_visual_position');
    $assert(!in_array('IR',array_column($r['lineas'],'codigo'),true),'zero_IR_omitted_by_existing_calculator');
    $reconciled=\App\Services\ConciliacionNomina::resumir($r['lineas'],$r);
    $assert($reconciled===['sueldos'=>100000,'comisiones'=>0,'propinas'=>0,'retenciones'=>7000,'adelantos'=>0,'absorcion'=>0,'fondo'=>93000,'neto'=>93000],'H08_exact_cent_reconciliation');
    $assert(LabW07::snapshot($observer)===$before,'both_previews_write_nothing');
    $milestones['preview']=['standard'=>['totals'=>$standard['totales'],'lines'=>$project($s['lineas'])],'reversed'=>['totals'=>$reversed['totales'],'lines'=>$project($r['lineas'])],'reconciliation_cents'=>$reconciled,'all_tables_unchanged'=>true];
    $stage='negative_structures_and_available_income';
    foreach (['invalid'=>['Tipo incompatible',\App\Exceptions\ContabilidadException::class],'duplicate'=>['duplicados',\App\Exceptions\ContabilidadException::class],'insufficient'=>['exceden los ingresos',\Exception::class]] as $label=>[$fragment,$type]) {
        $before=LabW07::snapshot($observer); $caught=null;
        try { $service->procesar($data((int)$fixtures['employees'][$label])); }
        catch (\Throwable $e) { $caught=$e; }
        $assert($caught!==null&&get_class($caught)===$type&&str_contains($caught->getMessage(),$fragment),$label.'_expected_domain_rejection');
        $assert(LabW07::snapshot($observer)===$before,$label.'_no_partial_effects_all_37_tables');
        $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),$label.'_rollback_level_zero');
        $milestones[$label]=['type'=>get_class($caught),'message'=>$caught->getMessage(),'employee'=>$fixtures['employees'][$label],'all_tables_unchanged'=>true];
    }
    $stage='duplicate_concept_SQL_constraint'; $before=LabW07::snapshot($observer); $duplicate=null;
    try { \App\Models\DetalleEstructuraSalarial::create(['salary_structure_id'=>$fixtures['structures']['reversed'],'codigo'=>'SAL_BASE','nombre'=>LabW07::RUN.' duplicate SQL key','tipo'=>'ingreso','calculadora'=>'salario_base','valor'=>0,'orden'=>901,'activo'=>true]); }
    catch (\Illuminate\Database\QueryException $e) { $duplicate=['sqlstate'=>$e->errorInfo[0]??null,'driver'=>$e->errorInfo[1]??null]; }
    $assert($duplicate===['sqlstate'=>'23000','driver'=>1062],'duplicate_structure_code_rejected_by_real_unique_index');
    $assert(LabW07::snapshot($observer)===$before,'duplicate_SQL_statement_no_effects');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'duplicate_SQL_zero_transaction_level');
    $milestones['duplicate_SQL']=$duplicate;
    $stage='post_write_rollback'; $before=LabW07::snapshot($observer); $armed=true; $checkpoint=[];
    $connection->getEventDispatcher()->listen(\Illuminate\Database\Events\TransactionCommitting::class,static function($event)use(&$armed,&$checkpoint,$connection,$runtime,$observer,$before):void {
        if (!$armed||$event->connection!==$connection||$connection->transactionLevel()!==1) { return; }
        $armed=false; $writer=LabW07::snapshot($runtime); $journals=[];
        foreach ($writer['asientos_contables'] as $entry) {
            if (!in_array($entry['id'],array_column($before['asientos_contables'],'id'),true)) { $journals[]=['entry'=>$entry,'lines'=>LabW05::journal($runtime,(int)$entry['id'])]; }
        }
        $checkpoint=['reached'=>true,'point'=>'outer_committing_after_paid_slip_complete_journal_and_run','transaction_level'=>$connection->transactionLevel(),'pdo_in_transaction'=>$runtime->inTransaction(),'writer_snapshot'=>$writer,'journals'=>$journals,'observer_unchanged'=>LabW07::snapshot($observer)===$before];
        throw new \RuntimeException('LAB_W07_POST_SLIP_CONCEPTS_NOM_SENTINEL');
    });
    $caught=false;
    try { $service->procesar($data((int)$fixtures['employees']['rollback'])); }
    catch (\RuntimeException $e) { $caught=$e->getMessage()==='LAB_W07_POST_SLIP_CONCEPTS_NOM_SENTINEL'; }
    finally { $armed=false; }
    $assert($caught&&($checkpoint['reached']??false),'real_post_write_sentinel_reached_and_rethrown');
    $assert($checkpoint['transaction_level']===1&&$checkpoint['pdo_in_transaction'],'sentinel_inside_outer_real_transaction_before_commit');
    $ws=$checkpoint['writer_snapshot'];
    $assert(count($ws['payroll_runs'])===1&&$ws['payroll_runs'][0]['estado']==='contabilizada','writer_saw_inserted_and_finalized_payroll_run');
    $assert(count($ws['salary_slips'])===1&&$ws['salary_slips'][0]['estado']==='pagada'&&$ws['salary_slips'][0]['neto_pagar']==='930.00','writer_saw_paid_slip_before_commit');
    $assert(count($ws['salary_slip_details'])===2&&array_column($ws['salary_slip_details'],'codigo')===['INSS','SAL_BASE'],'writer_saw_both_persisted_concepts');
    $assert(count($checkpoint['journals'])===1&&$checkpoint['journals'][0]['lines']===[['codigo'=>'1.1.1','debe'=>'0.00','haber'=>'930.00'],['codigo'=>'2.1.5','debe'=>'0.00','haber'=>'70.00'],['codigo'=>'6.7','debe'=>'1000.00','haber'=>'0.00']],'writer_saw_all_three_exact_journal_lines');
    $entry=$checkpoint['journals'][0]['entry'];
    $assert((int)$ws['salary_slips'][0]['asiento_contable_id']===(int)$entry['id']&&(int)$entry['referencia_id']===(int)$ws['salary_slips'][0]['id'],'writer_saw_slip_journal_bidirectional_origin');
    $assert($checkpoint['observer_unchanged'],'observer_did_not_see_uncommitted_payroll');
    $assert(LabW07::snapshot($observer)===$before,'rollback_restored_all_37_table_snapshots');
    $assert(LabW07::snapshot($runtime)===$before,'writer_matches_observer_after_rollback');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'rollback_final_level_zero');
    $milestones['rollback']=['checkpoint'=>$checkpoint,'all_rows_rolled_back'=>true];
    $stage='ordinary_real_payroll'; $before=LabW07::snapshot($observer);
    $run=$service->procesar($positive); $after=LabW07::snapshot($observer);
    $observedRun=LabW07::row($observer,'payroll_runs',(int)$run->id); $slips=LabW07::rows($after,'salary_slips','payroll_run_id',(int)$run->id);
    $assert(count($after['payroll_runs'])===1&&count($slips)===1&&count($after['salary_slips'])===1,'one_committed_run_and_one_slip'); $slip=$slips[0];
    $assert($run->estado==='contabilizada'&&$observedRun['estado']==='contabilizada'&&$observedRun['metodo_pago']==='efectivo'&&(int)$observedRun['creado_por']===7001,'run_status_method_and_creator');
    $assert($observedRun['total_ingresos']==='1000.00'&&$observedRun['total_deducciones']==='70.00'&&$observedRun['total_neto']==='930.00','run_totals_exact');
    $assert($slip['estado']==='pagada'&&$slip['salario_base']==='1000.00'&&$slip['total_ingresos']==='1000.00'&&$slip['total_deducciones']==='70.00'&&$slip['neto_pagar']==='930.00','slip_paid_base_and_totals_exact');
    $assert((int)$slip['employee_id']===(int)$fixtures['employees']['ordinary']&&(int)$slip['user_id']===7002&&$slip['periodo_inicio']==='2026-12-01'&&$slip['periodo_fin']==='2026-12-31'&&$slip['fecha_pago']==='2026-12-02','slip_employee_user_period_and_payment_date');
    $lines=LabW07::rows($after,'salary_slip_details','salary_slip_id',(int)$slip['id']);
    $assert($project($lines)===$project($r['lineas']),'persisted_concepts_match_actual_preview');
    $assert(count($lines)===2&&array_column($lines,'monto')===['70.00','1000.00']&&array_column($lines,'fuente')===['ley','estructura'],'only_exact_INSS_and_SAL_BASE_concepts');
    $actualReconciliation=\App\Services\ConciliacionNomina::resumir($lines,$slip);
    $assert($actualReconciliation===$reconciled,'H08_persisted_concepts_and_totals_reconciled_in_cents');
    $entry=LabW07::row($observer,'asientos_contables',(int)$slip['asiento_contable_id']); $journal=LabW05::journal($observer,(int)$entry['id']);
    $assert($entry['numero_asiento']==='NOM-'.str_pad((string)$slip['id'],6,'0',STR_PAD_LEFT)&&$entry['modulo_origen']==='nomina'&&(int)$entry['referencia_id']===(int)$slip['id']&&(int)$entry['usuario_id']===7001&&$entry['estado']==='contabilizado','journal_number_origin_user_and_status');
    $assert($journal===[['codigo'=>'1.1.1','debe'=>'0.00','haber'=>'930.00'],['codigo'=>'2.1.5','debe'=>'0.00','haber'=>'70.00'],['codigo'=>'6.7','debe'=>'1000.00','haber'=>'0.00']],'journal_exact_existing_accounts_and_amounts');
    $debit=0; $credit=0; foreach ($journal as $line) { $debit+=(int)round((float)$line['debe']*100); $credit+=(int)round((float)$line['haber']*100); }
    $assert($debit===100000&&$credit===100000,'journal_balanced_exact_integer_cents');
    $assert(count($after['asientos_contables'])===count($before['asientos_contables'])+1&&count($after['detalle_asientos'])===count($before['detalle_asientos'])+3,'only_one_complete_payroll_journal');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'positive_committed_no_outer_transaction');
    $milestones['ordinary']=['input'=>$positive,'run'=>$observedRun,'slip'=>$slip,'concepts'=>$lines,'reconciliation_cents'=>$actualReconciliation,'entry'=>$entry,'journal'=>$journal];
    $stage='ordinary_retry_and_overlap';
    foreach (['same_period'=>$positive,'overlap'=>$positive+[]] as $label=>$request) {
        if ($label==='overlap') { $request['periodo_inicio']='2026-12-15'; }
        $before=LabW07::snapshot($observer); $caught=null;
        try { $service->procesar($request); } catch (\Exception $e) { $caught=$e; }
        $assert($caught!==null&&str_contains($caught->getMessage(),'cobertura ordinaria activa'),$label.'_H07_rejected');
        $assert(LabW07::snapshot($observer)===$before,$label.'_no_second_slip_or_effect_any_table');
        $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),$label.'_level_zero');
        $milestones[$label]=['type'=>get_class($caught),'message'=>$caught->getMessage(),'all_tables_unchanged'=>true];
    }
    $stage='final_preservation'; $final=LabW07::snapshot($observer);
    foreach (array_diff(LabW07::tables(),['payroll_runs','salary_slips','salary_slip_details','asientos_contables','detalle_asientos']) as $t) { $assert($final[$t]===$prepared['snapshot'][$t],'no_unrelated_changes_'.$t); }
    $assert(LabW07::historical($observer),'all_W01_W06_rows_preserved');
    $assert(LabW07::artifactHashes()===$preflight['artifact_hashes'],'all_W01_W06_artifacts_and_reports_preserved');
    $assert($final['payrolls']===[]&&$final['attendances']===[]&&$final['shifts']===[],'no_legacy_payroll_or_unneeded_attendance_shift_fixtures');
    $assert(LabIdentity::verify($runtime,'lab_w01_runtime')['account']==='lab_w01_runtime@127.0.0.1'&&LabIdentity::verify($observer,'lab_w01_observer')['account']==='lab_w01_observer@127.0.0.1','final_identity_and_exact_grants');
    echo json_encode(['status'=>'passed','run'=>LabW07::RUN,'assertions'=>count($checks),'failed_assertions'=>0,'checks'=>$checks,'connections'=>['writer'=>$writerId,'observer'=>$observerId],'technical_defaults'=>config('salon.nomina'),'milestones'=>$milestones,'final_snapshot'=>$final,'prior_artifact_hashes'=>$preflight['artifact_hashes'],'historical_unchanged'=>true,'transaction_level'=>$connection->transactionLevel(),'http_kernel_exercised'=>false,'custom_concepts_authorized'=>false,'arrears_recovery_tested'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['status'=>'failed','stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_completed'=>count($checks),'checks'=>$checks,'milestones'=>$milestones];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w07-integration-failure.json',json_encode($safe,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)); echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}

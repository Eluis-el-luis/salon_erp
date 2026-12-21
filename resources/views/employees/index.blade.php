@extends('layouts.app')

@section('content')
<div x-data="employeeManager()">
    
    <!-- Encabezado -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
        <div>
            <h2 class="page-title">Gestión de Personal</h2>
            <p class="page-subtitle">Administra roles, salarios fijos y esquemas de comisiones históricas.</p>
        </div>
        <button @click="openCreateModal()" class="btn btn-primary">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zm3 8a6 6 0 01-1 3.333A6 6 0 016 21h3"></path></svg>
            Nuevo Empleado
        </button>
    </div>

    <!-- Tabla de Empleados -->
    <div class="card overflow-hidden">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-800 text-white">
                <tr>
                    <th scope="col" class="px-6 py-4 text-left text-xs font-black uppercase tracking-wider">Nombre</th>
                    <th scope="col" class="px-6 py-4 text-left text-xs font-black uppercase tracking-wider">Rol</th>
                    <th scope="col" class="px-6 py-4 text-left text-xs font-black uppercase tracking-wider">Salario Fijo</th>
                    <th scope="col" class="px-6 py-4 text-left text-xs font-black uppercase tracking-wider">Comisión (Vigente)</th>
                    <th scope="col" class="px-6 py-4 text-left text-xs font-black uppercase tracking-wider">Estado</th>
                    <th scope="col" class="px-6 py-4 text-right text-xs font-black uppercase tracking-wider">Acciones</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200 text-sm">
                @forelse ($empleados as $empleado)
                    @php
                        // Obtenemos la comisión real vigente
                        $comisionServicioReal = $empleado->esquemaActual ? $empleado->esquemaActual->porcentaje_comision : $empleado->comision_servicio;
                    @endphp
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="font-bold text-gray-900">{{ $empleado->name }}</div>
                            <div class="text-xs text-gray-500">{{ $empleado->email }}</div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-3 py-1 inline-flex text-xs leading-5 font-bold rounded-full 
                                {{ $empleado->role == 'admin' ? 'bg-purple-100 text-purple-800' : 
                                  ($empleado->role == 'estilista' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-800') }}">
                                {{ ucfirst($empleado->role) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap font-black text-emerald-600">
                            C$ {{ number_format($empleado->salario_fijo, 2) }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-gray-600">
                            <span class="font-bold text-gray-900">{{ number_format($comisionServicioReal, 2) }}%</span> 
                            <span class="text-xs text-gray-400 ml-1">(Servicios)</span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($empleado->is_active)
                                <span class="text-emerald-500 font-bold text-xs bg-emerald-50 px-2 py-1 rounded">● Activo</span>
                            @else
                                <span class="text-red-500 font-bold text-xs bg-red-50 px-2 py-1 rounded">● Inactivo</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right font-medium">
                            <!-- Pasamos el valor calculado a la función editEmployee -->
                            <a href="/rrhh/colaborador/{{ $empleado->empleado->id ?? 0 }}" class="text-emerald-600 hover:text-emerald-900 font-bold bg-emerald-50 py-1 px-3 rounded transition mr-2" @if(!$empleado->empleado) onclick="return false" title="Sin expediente RRHH" @endif>Perfil</a>
                            <button @click="editEmployee({{ $empleado }}, {{ $comisionServicioReal }})" class="text-blue-600 hover:text-blue-900 font-bold bg-blue-50 py-1 px-3 rounded transition mr-2">Editar</button>
                            @if($empleado->is_active)
                                <button @click="deactivateEmployee({{ $empleado->id }})" class="text-red-600 hover:text-red-900 font-bold bg-red-50 py-1 px-3 rounded transition">Baja</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center text-gray-500 text-sm font-bold">
                            No hay empleados registrados en el sistema.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- MODAL DE EMPLEADO -->
    <div x-show="openModal" class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
        <div class="flex items-center justify-center min-h-screen px-4 text-center">
            <div x-show="openModal" @click="openModal = false" class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity"></div>
            
            <div x-show="openModal" class="relative bg-white rounded-xl text-left overflow-hidden shadow-2xl transform transition-all sm:max-w-2xl sm:w-full z-10 p-6">
                
                <h3 class="text-xl font-black text-gray-900 border-b pb-3 mb-5" x-text="editMode ? 'Editar Empleado' : 'Registrar Nuevo Empleado'"></h3>
                
                <form class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <!-- Datos de Acceso -->
                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Nombre Completo <span class="text-red-500">*</span></label>
                        <input type="text" x-model="form.name" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500" placeholder="Ej. Ana Pérez">
                    </div>
                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Teléfono</label>
                        <input type="text" x-model="form.phone" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500" placeholder="Opcional">
                    </div>
                    
                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Correo (Usuario) <span class="text-red-500">*</span></label>
                        <input type="email" x-model="form.email" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500" placeholder="ejemplo@salon.com">
                    </div>
                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">
                            Contraseña 
                            <span x-show="!editMode" class="text-red-500 font-normal text-[10px] ml-1">* Mín. 8 caracteres</span>
                            <span x-show="editMode" class="text-gray-400 font-normal text-[10px] ml-1">(Opcional)</span>
                        </label>
                        <input type="password" x-model="form.password" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500" placeholder="••••••••">
                    </div>

                    <!-- Estructura Salarial -->
                    <div class="col-span-2 mt-2 border-t pt-5">
                        <h4 class="text-sm font-black text-emerald-700 mb-4">Estructura Salarial, Seguridad y Cargo</h4>
                    </div>

                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Rol en el Sistema <span class="text-red-500">*</span></label>
                        <select x-model="form.role" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500">
                            <option value="estilista">Estilista / Especialista</option>
                            <option value="recepcion">Recepción / Caja</option>
                            <option value="contador">Contador / Finanzas</option>
                            <option value="admin">Administrador</option>
                            <option value="alvaro">Álvaro (Propietario)</option>
                        </select>
                    </div>
                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Salario Fijo Mensual (C$) <span class="text-red-500">*</span></label>
                        <input type="number" step="0.01" min="0" x-model.number="form.salario_fijo" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500 font-bold">
                    </div>

                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Comisión por Servicios (%)</label>
                        <input type="number" step="0.01" min="0" max="100" x-model.number="form.comision_servicio" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500 font-bold" placeholder="Ej. 30">
                    </div>
                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Comisión por Productos (%)</label>
                        <input type="number" step="0.01" min="0" max="100" x-model.number="form.comision_producto" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500 font-bold">
                    </div>

                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">PIN de Seguridad (4-6 dígitos)</label>
                        <input type="text" x-model="form.pin_seguridad" maxlength="6" inputmode="numeric" placeholder="Solo números, 4-6 dígitos" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500 font-bold text-center tracking-widest" @keydown="pinKeydown($event)">
                        <p class="text-xs text-gray-400 mt-1">Para autorización de acciones críticas (arqueos, anulaciones, aprobaciones). Se guarda encriptado.</p>
                    </div>

                    <!-- Expediente RRHH (Employee) -->
                    <div class="col-span-2 mt-2 border-t pt-5">
                        <h4 class="text-sm font-black text-emerald-700 mb-4">Expediente RRHH (Contrato)</h4>
                    </div>

                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Tipo de Contrato</label>
                        <select x-model="form.tipo_contrato" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500">
                            <option value="indefinido">Indefinido</option>
                            <option value="plazo_fijo">Plazo Fijo</option>
                            <option value="obra_labor">Obra o Labor</option>
                            <option value="servicios_profesionales">Servicios Profesionales</option>
                        </select>
                    </div>
                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Fecha de Ingreso</label>
                        <input type="date" x-model="form.fecha_ingreso" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700 focus:ring-emerald-500 focus:border-emerald-500">
                    </div>
                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Cargo</label>
                        <input type="text" x-model="form.cargo" maxlength="120" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700" placeholder="Ej. Estilista Senior">
                    </div>
                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Documento de Identidad</label>
                        <input type="text" x-model="form.documento_identidad" maxlength="50" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700">
                    </div>
                    <div class="col-span-2 md:col-span-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1">Número INSS (NSS)</label>
                        <input type="text" x-model="form.nss" maxlength="50" class="w-full shadow-sm border-gray-300 rounded-lg py-2 px-3 text-gray-700">
                    </div>
                </form>
                
                <div class="mt-6 flex justify-end gap-3 pt-4 border-t">
                    <button @click="openModal = false" type="button" class="btn btn-secondary">Cancelar</button>
                    <button @click="saveEmployee()" type="button" class="btn btn-primary">Guardar</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function employeeManager() {
        return {
            openModal: false,
            editMode: false,
            editId: null,
            sensibleOriginal: null,

            form: {
                name: '', email: '', password: '', phone: '',
                role: 'estilista', salario_fijo: 0, comision_servicio: 0, comision_producto: 0,
                tipo_contrato: 'indefinido', fecha_ingreso: '', cargo: '', documento_identidad: '', nss: '',
                pin_seguridad: ''
            },

            resetForm() {
                this.editMode = false;
                this.editId = null;
                this.sensibleOriginal = null;
                this.form = {
                    name: '', email: '', password: '', phone: '',
                    role: 'estilista', salario_fijo: 0, comision_servicio: 0, comision_producto: 0,
                    tipo_contrato: 'indefinido', fecha_ingreso: '', cargo: '', documento_identidad: '', nss: '',
                    pin_seguridad: ''
                };
            },

            // Solo permitir dígitos en PIN
            pinKeydown(event) {
                if (!/^\d$/.test(event.key) && !['Backspace', 'Delete', 'ArrowLeft', 'ArrowRight', 'Tab'].includes(event.key)) {
                    event.preventDefault();
                }
            },

            openCreateModal() {
                this.resetForm();
                this.openModal = true;
            },

            // Recibimos la comisión real como segundo parámetro
            editEmployee(employee, comisionReal) {
                this.editMode = true;
                this.editId = employee.id;
                // Valores sensibles originales: si cambian al guardar, se pide el motivo (bitácora).
                this.sensibleOriginal = {
                    email: employee.email, role: employee.role,
                    salario_fijo: Number(employee.salario_fijo || 0),
                    comision_servicio: Number(comisionReal || 0),
                    comision_producto: Number(employee.comision_producto || 0)
                };
                this.form = {
                    name: employee.name,
                    email: employee.email,
                    password: '', 
                    phone: employee.phone || '',
                    role: employee.role,
                    salario_fijo: employee.salario_fijo,
                    comision_servicio: comisionReal, // Usamos la que viene del esquema
                    comision_producto: employee.comision_producto,
                    // Expediente RRHH
                    tipo_contrato: employee.empleado?.tipo_contrato || 'indefinido',
                    fecha_ingreso: employee.empleado?.fecha_ingreso || '',
                    cargo: employee.empleado?.cargo || '',
                    documento_identidad: employee.empleado?.documento_identidad || '',
                    nss: employee.empleado?.nss || '',
                    pin_seguridad: '' // PIN no se muestra por seguridad; dejar vacío para no cambiar
                };
                this.openModal = true;
            },

            async saveEmployee() {
                if(this.form.name === '' || this.form.email === '') {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Nombre y correo son obligatorios.' }));
                    return;
                }

                let url = this.editMode ? `/empleados/${this.editId}` : '/empleados';
                let method = this.editMode ? 'PUT' : 'POST';

                let payload = { ...this.form };
                if (this.editMode && this.sensibleOriginal) {
                    const o = this.sensibleOriginal;
                    const cambioSensible = this.form.email !== o.email || this.form.role !== o.role
                        || Math.round(Number(this.form.salario_fijo || 0) * 100) !== Math.round(o.salario_fijo * 100)
                        || Math.round(Number(this.form.comision_servicio || 0) * 100) !== Math.round(o.comision_servicio * 100)
                        || Math.round(Number(this.form.comision_producto || 0) * 100) !== Math.round(o.comision_producto * 100)
                        || (this.form.password || '') !== '' || (this.form.pin_seguridad || '') !== '';
                    if (cambioSensible) {
                        const motivo = (prompt('Motivo del cambio de rol, correo, sueldo, comisiones, contraseña o PIN (obligatorio, mínimo 5 caracteres):') || '').trim();
                        if (motivo.length < 5) {
                            if (motivo !== '') alert('El motivo debe tener al menos 5 caracteres.');
                            return;
                        }
                        payload.motivo = motivo;
                    }
                }

                try {
                    let response = await fetch(url, {
                        method: method,
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify(payload)
                    });

                    const contentType = response.headers.get("content-type") || "";
                    if (!contentType.includes("application/json")) {
                        window.dispatchEvent(new CustomEvent('notify', { detail: 'El servidor devolvió un error inesperado (HTTP ' + response.status + '). Revisa los logs del sistema.' }));
                        return;
                    }

                    let data = await response.json();

                    if (response.ok) {
                        window.dispatchEvent(new CustomEvent('notify', { detail: data.message }));
                        this.openModal = false;
                        setTimeout(() => { window.location.reload(); }, 1000);
                    } else {
                        let partes = [];
                        if (data.error) partes.push(data.error);
                        if (data.errors) {
                            Object.values(data.errors).forEach(function (mensajes) {
                                mensajes.forEach(function (m) { partes.push('• ' + m); });
                            });
                        }
                        if (data.detalle) partes.push('Detalle: ' + data.detalle);
                        let errorMessage = partes.length ? partes.join('  ') : 'Error al guardar los datos.';
                        window.dispatchEvent(new CustomEvent('notify', { detail: errorMessage }));
                    }
                } catch (error) {
                    console.error("Error:", error);
                }
            },

            deactivateEmployee(id) {
                // Fase D: la baja de un usuario exige motivo (queda en la bitácora).
                const motivo = (prompt('Motivo de la baja del colaborador (obligatorio, mínimo 5 caracteres):') || '').trim();
                if (motivo.length < 5) {
                    if (motivo !== '') alert('El motivo debe tener al menos 5 caracteres.');
                    return;
                }
                window.dispatchEvent(new CustomEvent('open-confirm', {
                    detail: {
                        message: '¿Estás seguro de dar de baja a este empleado? No podrá acceder al sistema.',
                        action: () => this.processDeactivation(id, motivo)
                    }
                }));
            },

            async processDeactivation(id, motivo) {
                try {
                    let response = await fetch(`/empleados/${id}`, {
                        method: 'DELETE',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ motivo: motivo })
                    });

                    if (response.ok) {
                        window.dispatchEvent(new CustomEvent('notify', { detail: '¡Empleado dado de baja!' }));
                        setTimeout(() => { window.location.reload(); }, 1000);
                    } else {
                        let data = await response.json().catch(() => ({}));
                        let msg = (data.error || 'No se pudo dar de baja al colaborador') + (data.detalle ? ' Detalle: ' + data.detalle : '');
                        window.dispatchEvent(new CustomEvent('notify', { detail: msg }));
                    }
                } catch (error) {
                    console.error(error);
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Error de red al dar de baja: ' + error.message }));
                }
            }
        }
    }
</script>
@endsection
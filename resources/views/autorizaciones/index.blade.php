@extends('layouts.app')

@section('title', 'Autorizadores por acción')

@section('content')
<div class="space-y-6">

    <div>
        <h2 class="page-title">Autorizadores por acción</h2>
        <p class="page-subtitle">Álvaro siempre autoriza todas las acciones. Aquí eliges a quién delegas el PIN de cada una: un delegado solo vale para las acciones que marques. Cada cambio queda en la bitácora.</p>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border-l-4 border-emerald-500 p-4 rounded-r text-sm text-emerald-800 font-bold">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-red-50 border-l-4 border-red-500 p-4 rounded-r">
            @foreach($errors->all() as $error)
                <p class="text-sm text-red-700 font-bold">{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        @foreach($acciones as $accion)
            @php $elegidos = $delegados[$accion['clave']] ?? []; @endphp
            <form method="POST" action="{{ url('/autorizaciones') }}" class="card p-6 space-y-3">
                @csrf
                <input type="hidden" name="accion" value="{{ $accion['clave'] }}">
                <div>
                    <h3 class="font-bold text-gray-900">{{ $accion['etiqueta'] }}</h3>
                    <p class="text-xs text-gray-500">
                        {{ $accion['propio'] ? 'Vale el PIN propio o el de un autorizador.' : 'Exige el PIN de un autorizador; el propio no vale.' }}
                        {{ $accion['exento_alvaro'] ? 'Álvaro queda exento.' : 'Álvaro también teclea el suyo.' }}
                    </p>
                </div>
                <div class="space-y-1">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" checked disabled> <span class="font-bold">Álvaro</span> <span class="text-xs text-gray-400">(siempre)</span>
                    </label>
                    @forelse($candidatos as $candidato)
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="usuarios[]" value="{{ $candidato->id }}" @checked(in_array($candidato->id, $elegidos))>
                            {{ $candidato->name }} <span class="text-xs text-gray-400">({{ $candidato->role }})</span>
                        </label>
                    @empty
                        <p class="text-xs text-gray-400">No hay usuarios activos con PIN de seguridad para delegar.</p>
                    @endforelse
                </div>
                <button type="submit" class="btn btn-primary">Guardar</button>
            </form>
        @endforeach
    </div>
</div>
@endsection

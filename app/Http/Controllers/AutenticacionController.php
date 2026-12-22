<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AutenticacionController extends Controller
{
    // Mostrar el formulario de Login
    public function mostrarFormularioLogin()
    {
        // Si el usuario ya inició sesión, lo mandamos a su página según rol
        if (Auth::check()) {
            return redirect(auth()->user()->rutaInicio());
        }
        return view('auth.login');
    }

    // Procesar las credenciales
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // Un colaborador dado de baja (is_active = false) no inicia sesión, con
        // el mismo mensaje genérico que unas credenciales incorrectas.
        if (Auth::attempt($credentials + ['is_active' => true])) {
            $request->session()->regenerate();
            
            // Redirigir según rol a una página que SÍ pueda acceder:
            // - alvaro, contador -> Dashboard (/)
            // - admin -> Bancos/Reportes (/bancos)
            // - recepcion -> POS (/pos)
            // - estilista -> Agenda (/agenda)
            $redirectTo = auth()->user()->rutaInicio();

            // NO usar intended() para evitar que roles sin acceso al dashboard
            // sean redirigidos a / por una URL "intencionada" previa.
            return redirect($redirectTo);
        }

        // Si falla, lo devolvemos con un mensaje de error
        return back()->withErrors([
            'email' => 'Las credenciales no coinciden con nuestros registros.',
        ])->onlyInput('email');
    }

    // Cerrar sesión
    public function logout(Request $request)
    {
        // Verificar si el usuario tiene una caja abierta antes de cerrar sesión
        $userId = auth()->id();
        $cajaAbierta = \App\Models\SesionCaja::where('user_id', $userId)
            ->where('estado', 'abierta')
            ->exists();

        // Si hay caja abierta, BLOQUEAR el logout y redirigir de vuelta con el aviso. Se envía como
        // flash de sesión (igual que la demo) y no como error de validación: la plantilla lo muestra
        // en cualquier pantalla, con el enlace al arqueo (cerrar_caja_url), aunque la vista de origen
        // no imprima $errors.
        if ($cajaAbierta) {
            return redirect()->back()
                ->with('error', 'Tienes una caja abierta. Debes cerrar tu turno (arqueo) antes de cerrar sesión.')
                ->with('cerrar_caja_url', url('/caja/arqueo'));
        }

        // Cerramos la sesión solo si no hay caja abierta
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'pin_seguridad'])]
#[Hidden(['password', 'remember_token', 'pin_seguridad', 'pin_code'])]
class Usuario extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'pin_seguridad',
        'role_id', 
        'role',
        'salario_fijo',
        'comision_servicio',
        'comision_producto',
        'phone',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'pin_seguridad', // Ocultamos el PIN por seguridad
        'pin_code', // Ocultamos el PIN por seguridad
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Pagina de inicio del rol: a donde lo manda el login y a donde apuntan el logo del menu y
     * el boton "inicio" de la pagina 403. Solo alvaro y contador tienen Dashboard (/); admin no.
     */
    public function rutaInicio(): string
    {
        return match ($this->role) {
            'alvaro', 'contador' => '/',
            'admin' => '/bancos',
            'estilista' => '/agenda',
            default => '/pos',
        };
    }

    // Relaciones
    public function rol()
    {
        return $this->belongsTo(Rol::class);
    }

    public function ventas()
    {
        return $this->hasMany(Venta::class, 'cashier_id');
    }

    public function serviciosRealizados()
    {
        return $this->hasMany(DetalleVenta::class, 'stylist_id');
    }

    public function gastos()
    {
        return $this->hasMany(Gasto::class, 'user_id');
    }

    public function nominas()
    {
        return $this->hasMany(Nomina::class, 'user_id');
    }

    // Las citas que el estilista tiene agendadas
    public function citas()
    {
        return $this->belongsToMany(Cita::class, 'appointment_user', 'user_id', 'appointment_id');
    }

    public function asistencias()
    {
        return $this->hasMany(Asistencia::class, 'user_id');
    }

    // Relación: Un empleado puede tener muchos adelantos
    public function adelantos()
    {
        return $this->hasMany(Adelanto::class, 'user_id');
    }

    public function esquemasComision()
    {
        return $this->hasMany(EsquemaComision::class, 'empleado_id');
    }

    public function esquemaActual()
    {
        // Devuelve el esquema que no tiene fecha de caducidad o cuya fecha no ha pasado
        return $this->hasOne(EsquemaComision::class, 'empleado_id')
                    ->where(function ($query) {
                        $query->whereNull('vigente_hasta')
                              ->orWhere('vigente_hasta', '>=', now());
                    })
                    ->latest('vigente_desde');
    }

    public function comisionesGeneradas()
    {
        return $this->hasMany(ComisionGenerada::class, 'empleado_id');
    }

    // HRMS: expediente RRHH del colaborador (Employee separado del User)
    public function empleado()
    {
        return $this->hasOne(Empleado::class, 'user_id');
    }
}


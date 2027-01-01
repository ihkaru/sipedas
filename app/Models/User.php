<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property-read \App\Models\Pegawai|null $pegawai
 */
class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable, HasRoles, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = [];


    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'appearance_prefs' => 'array',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Allowed domains/roles for panel access
        return $this->hasAnyRole(['super_admin', 'operator_umum', 'kepala_satker', 'ppspm', 'ppk', 'bendahara', 'pegawai'])
            || str_contains($this->email, '@bps.go.id')
            || config('satker.auth.mode') === 'email_password'
            || app()->environment('local');
    }

    /**
     * @return HasOne<Pegawai, $this>
     */
    public function pegawai(): HasOne
    {
        return $this->hasOne(Pegawai::class, "email", "email");
    }
    public function updatePassword($passwordLama, $passwordBaru, bool $checkRole = true)
    {
        if ($this->canGantiPassword($checkRole) || Hash::check($passwordLama, $this->password)) {
            $this->update([
                'password' => Hash::make($passwordBaru)
            ]);
            return true;
        }
        return null;
    }
    public function canGantiPassword(bool $checkRole = true)
    {
        if (!$checkRole) return true;
        return $this->hasRole('super_admin') || $this->hasRole('kepala_satker');
    }
    public static function getPpspm($withPegawai = true)
    {
        if ($withPegawai) return self::role('ppspm')->with('pegawai')->get();
        return self::role('ppspm')->get();
    }
    public static function getBendahara($withPegawai = true)
    {
        if ($withPegawai) return self::role('bendahara')->with('pegawai')->get();
        return self::role('bendahara')->get();
    }
    public static function getPpk($withPegawai = true)
    {
        if ($withPegawai) return self::role('ppk')->with('pegawai')->get();
        return self::role('ppk')->get();
    }
    public static function getKepalaSatker($withPegawai = true)
    {
        if ($withPegawai) return self::role('kepala_satker')->with('pegawai')->get();
        return self::role('kepala_satker')->get();
    }
    public static function getTestPegawai($withPegawai = true)
    {
        if ($withPegawai) return self::where("email", "ihzakarunia@bps.go.id")->with('pegawai')->get();
        return self::where("email", "ihzakarunia@bps.go.id")->get();
    }
    public static function getTestUser(): ?User
    {
        if (config('app.whatsapp_test_mode')) {
            $testUserId = config('app.whatsapp_test_user_id');
            if ($testUserId) {
                return self::find($testUserId);
            }
        }
        return null;
    }
}

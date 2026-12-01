<?php

namespace Modules\Medicina\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Perfil do médico (med_medicos · US-MED-001/005). Só usuário com perfil ATIVO escreve no
 * prontuário e lê nota de psiquiatria. Quem cadastra é a gestão (`medicina.gerir`); o médico
 * não se declara sozinho. Desativar não apaga: os registros dele continuam assinados por ele.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $user_id
 * @property string                          $crm_numero
 * @property string                          $crm_uf
 * @property string                          $especialidade
 * @property string|null                     $rqe
 * @property bool                            $ativo
 * @property int|null                        $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User                       $usuario
 */
class Medico extends Model
{
    use HasBusinessScope;

    protected $table = 'med_medicos';

    protected $fillable = ['business_id', 'user_id', 'crm_numero', 'crm_uf', 'especialidade', 'rqe', 'ativo', 'created_by'];

    protected $casts = ['user_id' => 'integer', 'ativo' => 'boolean'];

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @param  Builder<Medico>  $q
     * @return Builder<Medico>
     */
    public function scopeAtivos(Builder $q): Builder
    {
        return $q->where($q->qualifyColumn('ativo'), true);
    }

    /** "CRM 12345/SC" — como sai no prontuário. */
    public function crm(): string
    {
        return "CRM {$this->crm_numero}/{$this->crm_uf}";
    }

    public function nome(): string
    {
        $u = $this->usuario;

        return $u !== null ? trim(($u->first_name ?? '').' '.($u->last_name ?? '')) : 'Médico #'.$this->id;
    }

    public static function rotuloEspecialidade(string $codigo): string
    {
        return (string) config("medicina.especialidades.{$codigo}", $codigo);
    }
}

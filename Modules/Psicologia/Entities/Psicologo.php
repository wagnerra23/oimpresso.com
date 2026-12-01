<?php

namespace Modules\Psicologia\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Perfil CRP do psicólogo na empresa (psi_psicologos · US-PSI-001). Sem perfil ativo não se escreve
 * nem se lê registro privado, mesmo com a permissão do módulo.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $user_id
 * @property string                          $crp
 * @property string                          $uf
 * @property bool                            $ativo
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User|null                  $usuario
 */
class Psicologo extends Model
{
    use HasBusinessScope;

    protected $table = 'psi_psicologos';

    protected $fillable = ['business_id', 'user_id', 'crp', 'uf', 'ativo'];

    protected $casts = ['user_id' => 'integer', 'ativo' => 'boolean'];

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function nome(): string
    {
        return $this->usuario !== null ? trim($this->usuario->first_name.' '.$this->usuario->last_name) : 'Usuário #'.$this->user_id;
    }

    /** "CRP 12/34567 · SC" — como sai nos documentos. */
    public function inscricao(): string
    {
        return "CRP {$this->crp} · {$this->uf}";
    }
}
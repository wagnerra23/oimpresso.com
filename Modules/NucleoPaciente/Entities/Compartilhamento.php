<?php

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * A autorização do paciente para UM profissional (np_compartilhamentos · ADR 0474 D3). Mora na
 * empresa do paciente; o destino (clínica + usuário do profissional) é fixo — o banco recusa trocar.
 * Revogar preenche `revogado_em` e não volta.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $contact_id
 * @property int|null                        $convite_id
 * @property int                             $destino_business_id
 * @property int                             $destino_user_id
 * @property int                             $destino_contact_id
 * @property bool                            $ver_documentos
 * @property bool                            $ver_etapas
 * @property bool                            $ver_evolucao
 * @property bool                            $ver_diario
 * @property bool                            $escrever_plano
 * @property \Illuminate\Support\Carbon      $aceito_em
 * @property \Illuminate\Support\Carbon|null $revogado_em
 */
class Compartilhamento extends Model
{
    use HasBusinessScope;

    /**
     * As 5 permissões, na ordem da tela, com o texto que o paciente lê. A 5ª, "Diário e remédios"
     * (US-ASSOC-047 · UC-AAEQ-01), nasce desligada e só a pessoa liga.
     */
    public const PERMISSOES = [
        'ver_documentos' => 'Ver meus documentos',
        'ver_etapas' => 'Ver as etapas do meu laudo',
        'ver_evolucao' => 'Ver o que a equipe registrou',
        'escrever_plano' => 'Escrever no meu plano',
        'ver_diario' => 'Diário e remédios',
    ];

    /** O que vem marcado no convite: ver o andamento e registrar no plano; documentos, evolução e diário, o paciente marca. */
    public const PADRAO = ['ver_documentos' => false, 'ver_etapas' => true, 'ver_evolucao' => false, 'escrever_plano' => true, 'ver_diario' => false];

    protected $table = 'np_compartilhamentos';

    protected $fillable = [
        'business_id', 'contact_id', 'convite_id', 'destino_business_id', 'destino_user_id', 'destino_contact_id',
        'ver_documentos', 'ver_etapas', 'ver_evolucao', 'escrever_plano', 'ver_diario', 'aceito_em', 'revogado_em',
    ];

    protected $casts = [
        'ver_documentos' => 'boolean',
        'ver_etapas' => 'boolean',
        'ver_evolucao' => 'boolean',
        'escrever_plano' => 'boolean',
        'ver_diario' => 'boolean',
        'aceito_em' => 'datetime',
        'revogado_em' => 'datetime',
    ];

    public function vigente(): bool
    {
        return $this->revogado_em === null;
    }

    /** @return array<string, bool> */
    public function permissoes(): array
    {
        $saida = [];
        foreach (array_keys(self::PERMISSOES) as $p) {
            $saida[$p] = (bool) $this->getAttribute($p);
        }

        return $saida;
    }

    /**
     * Só as chaves conhecidas, como booleano. Chave fora da lista é ignorada.
     *
     * @param  array<string, mixed>  $entrada
     * @return array<string, bool>
     */
    public static function normalizar(array $entrada, array $base = self::PADRAO): array
    {
        $saida = [];
        foreach (array_keys(self::PERMISSOES) as $p) {
            $saida[$p] = array_key_exists($p, $entrada) ? filter_var($entrada[$p], FILTER_VALIDATE_BOOLEAN) : (bool) ($base[$p] ?? false);
        }

        return $saida;
    }
}
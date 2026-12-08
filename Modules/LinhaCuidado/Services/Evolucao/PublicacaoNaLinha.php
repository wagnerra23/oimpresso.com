<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Evolucao;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Entities\Consentimento;
use Modules\LinhaCuidado\Entities\Evolucao;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\RegistroDeAcesso;

/**
 * Porta única para um módulo de profissão publicar no plano (US-LC-006 · ADR 0461 D4/D5).
 *
 * O módulo dono do prontuário chama aqui com o texto que o profissional escreveu para a equipe.
 * O LinhaCuidado nunca lê o prontuário de outro módulo. Regras: o autor está na equipe como
 * profissional, o paciente consentiu e o consentimento não foi revogado; tudo fica no log.
 */
class PublicacaoNaLinha
{
    public const ORIGENS = ['linhacuidado', 'medicina', 'psicologia', 'nutricao', 'servicosocial', 'fisio', 'educacaofisica', 'terapiaocupacional'];

    public function __construct(
        private readonly LinhaCuidadoAcesso $acesso,
        private readonly RegistroDeAcesso $log,
    ) {}

    public function consentimentoVigente(Plano $plano): ?Consentimento
    {
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        return Consentimento::query()->vigentes()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->latest('id')->first();
    }

    /**
     * @param  array<string, int|float>  $escores  números que o profissional decidiu mostrar
     *
     * @throws PublicacaoRecusada
     */
    public function publicar(Plano $plano, Authenticatable $autor, string $origem, string $titulo, string $resumo, array $escores = []): Evolucao
    {
        $membro = $this->acesso->membroDoUsuario($plano, $autor);
        if ($membro === null || $membro->tipo !== 'profissional') {
            throw new PublicacaoRecusada('Só um profissional da equipe publica no plano.');
        }
        if (! in_array($origem, self::ORIGENS, true)) {
            throw new PublicacaoRecusada('Origem desconhecida.');
        }
        if ($this->consentimentoVigente($plano) === null) {
            throw new PublicacaoRecusada('O paciente ainda não consentiu em compartilhar com a equipe.');
        }
        if (trim($resumo) === '' || trim($titulo) === '') {
            throw new PublicacaoRecusada('Título e resumo são obrigatórios.');
        }
        foreach ($escores as $nome => $valor) {
            if (! is_string($nome) || ! is_numeric($valor)) {
                throw new PublicacaoRecusada('Escore publicado precisa de nome e número.');
            }
        }

        $e = Evolucao::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'membro_id' => $membro->id,
            'origem' => $origem,
            'titulo' => mb_substr(trim($titulo), 0, 160),
            'resumo' => trim($resumo),
            'escores' => $escores === [] ? null : array_map(fn ($v) => $v + 0, $escores),
            'publicado_em' => now(),
        ]);
        $this->log->registrar($plano, $autor, 'evolucao_publicada', ['evolucao_id' => $e->id, 'origem' => $origem]);

        return $e;
    }
}

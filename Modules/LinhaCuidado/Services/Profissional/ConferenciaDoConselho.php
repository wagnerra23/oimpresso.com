<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Profissional;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\LinhaCuidado\Contracts\ConsultaDoConselho;
use Modules\LinhaCuidado\Entities\RegistroConselho;
use Modules\LinhaCuidado\Entities\VinculoProfissional;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;

/**
 * Serviço ÚNICO do registro profissional conferido (US-LC-017 · ADR 0472). Os perfis de cada
 * módulo de profissão (Medicina, Psicologia, Nutricao, ServicoSocial, EducacaoFisica,
 * TerapiaOcupacional, Fisio) perguntam aqui se o usuário escreve — nenhum módulo repete a regra.
 *
 * Regra: na empresa da sessão, o usuário escreve no prontuário da profissão só se tem registro
 * no conselho DAQUELA profissão com situação `ativo`, conferido na consulta pública há no máximo
 * `linhacuidado.conselho.validade_dias`. Pendente, suspenso, cancelado, não encontrado ou vencido:
 * lê o que a permissão deixa e não escreve.
 *
 * Vale onde a empresa tem a linha de cuidado (pacote `linhacuidado_module`) e a chave
 * `linhacuidado.conselho.exigir_conferencia` está ligada (padrão: ligada). Clínica de fisioterapia
 * sem a linha de cuidado não muda (o Fisio segue com o CREFITO do perfil, US-FISIO-005).
 */
class ConferenciaDoConselho
{
    /** Profissão (módulo) → conselho que dá o direito de escrever no prontuário dela. */
    public const PROFISSOES = [
        'medicina' => 'CRM',
        'psicologia' => 'CRP',
        'nutricao' => 'CRN',
        'servicosocial' => 'CRESS',
        'educacaofisica' => 'CREF',
        'terapiaocupacional' => 'CREFITO',
        'fisio' => 'CREFITO',
    ];

    /** Papel da equipe do LinhaCuidado → profissão (para o laudo conjunto, escrito por seções de papel). */
    public const PAPEIS = [
        'medico' => 'medicina',
        'psicologo' => 'psicologia',
        'nutricionista' => 'nutricao',
        'assistente_social' => 'servicosocial',
        'educador_fisico' => 'educacaofisica',
        'terapeuta_ocupacional' => 'terapiaocupacional',
        'fisioterapeuta' => 'fisio',
    ];

    public function __construct(
        private readonly ConsultaDoConselho $consulta,
        private readonly LinhaCuidadoAcesso $linha,
    ) {}

    public static function conselhoDa(string $profissao): string
    {
        return self::PROFISSOES[$profissao] ?? throw new InvalidArgumentException("Profissão sem conselho mapeado: {$profissao}");
    }

    /** A empresa exige registro conferido para escrever? */
    public function exigida(int $businessId): bool
    {
        return (bool) config('linhacuidado.conselho.exigir_conferencia', true)
            && $businessId > 0
            && $this->linha->pacoteAtivo($businessId);
    }

    /** Registro do usuário naquele conselho, na empresa (da sessão, se não for dada). */
    public function registro(Authenticatable $user, string $conselho, ?int $businessId = null): ?RegistroConselho
    {
        $biz = $businessId ?? (int) session('user.business_id');

        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        return RegistroConselho::query()->where('business_id', $biz)
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->where('conselho', $conselho)->first();
    }

    /** Registro conferido, ativo e dentro da validade da conferência. */
    public function conferido(?RegistroConselho $registro): bool
    {
        if ($registro === null || ! $registro->liberaEscrita() || $registro->conferido_em === null) {
            return false;
        }
        $dias = (int) config('linhacuidado.conselho.validade_dias', 365);

        return $dias <= 0 || $registro->conferido_em->greaterThanOrEqualTo(now()->subDays($dias));
    }

    /**
     * Porta única: o usuário escreve no prontuário desta profissão, nesta empresa?
     *
     * Com `$numero`/`$uf` (o registro que o módulo carimba no prontuário — o do papel na equipe ou
     * o do perfil), exige que seja o MESMO registro conferido: ninguém escreve com o número de outra
     * pessoa tendo conferido o seu. A comparação ignora pontuação ("12/34567" = "1234567").
     */
    public function podeEscreverNaProfissao(Authenticatable $user, string $profissao, ?int $businessId = null, ?string $numero = null, ?string $uf = null): bool
    {
        $conselho = self::conselhoDa($profissao);
        $biz = $businessId ?? (int) session('user.business_id');
        if (! $this->exigida($biz)) {
            return true;
        }
        $registro = $this->registro($user, $conselho, $biz);
        if (! $this->conferido($registro)) {
            return false;
        }
        if ($numero !== null && self::digitos($numero) !== self::digitos($registro->numero)) {
            return false;
        }

        return $uf === null || strtoupper(trim($uf)) === strtoupper(trim($registro->uf));
    }

    private static function digitos(string $numero): string
    {
        return (string) preg_replace('/[^0-9A-Za-z]/', '', strtoupper($numero));
    }

    /** Mesma porta, pelo papel na equipe do plano (seções do laudo conjunto). Papel sem conselho → não escreve. */
    public function podeEscreverNoPapel(Authenticatable $user, string $papel, ?int $businessId = null): bool
    {
        $profissao = self::PAPEIS[$papel] ?? null;

        return $profissao !== null && $this->podeEscreverNaProfissao($user, $profissao, $businessId);
    }

    /** Frase para o 403/aviso da tela, sem expor dado de outra pessoa. */
    public function motivo(Authenticatable $user, string $profissao, ?int $businessId = null): string
    {
        $conselho = self::conselhoDa($profissao);
        $registro = $this->registro($user, $conselho, $businessId);
        if ($registro === null) {
            return "Seu registro no {$conselho} ainda não foi cadastrado nesta associação: você lê, mas não escreve no prontuário.";
        }
        if ($registro->situacao === 'ativo' && $registro->conferido_em !== null) {
            return "A conferência do seu {$conselho} venceu: peça uma nova conferência para voltar a escrever.";
        }

        return "Seu registro no {$conselho} está ".mb_strtolower(RegistroConselho::SITUACOES[$registro->situacao] ?? $registro->situacao).': você lê, mas não escreve no prontuário.';
    }

    /**
     * A pessoa por trás do usuário: o login de origem quando o usuário nasceu de um vínculo
     * (ADR 0472 D2), senão o próprio usuário. Assim o profissional não confere o próprio registro
     * nem pelo usuário que tem em outra associação.
     */
    private function pessoa(int $userId): int
    {
        // SUPERADMIN: o vínculo mora na empresa do usuário; só se lê o login de origem dele.
        $origem = VinculoProfissional::withoutGlobalScopes()->where('user_id', $userId)->value('origem_user_id');

        return (int) ($origem ?: $userId);
    }

    /** Cadastra (ou atualiza o número de) um registro e tenta conferir pelo driver. */
    public function cadastrar(int $businessId, int $userId, string $conselho, string $numero, string $uf, Authenticatable $por): RegistroConselho
    {
        if (! in_array($conselho, RegistroConselho::CONSELHOS, true)) {
            throw ValidationException::withMessages(['conselho' => 'Conselho fora da lista (CRM, CRP, CRN, CREFITO, CREF, CRESS).']);
        }
        $uf = strtoupper(trim($uf));
        $numero = trim($numero);

        $registro = DB::transaction(function () use ($businessId, $userId, $conselho, $numero, $uf, $por) {
            $r = RegistroConselho::query()->where('business_id', $businessId)->where('user_id', $userId)
                ->where('conselho', $conselho)->lockForUpdate()->first();
            if ($r === null) {
                $r = new RegistroConselho(['business_id' => $businessId, 'user_id' => $userId, 'conselho' => $conselho, 'created_by' => (int) $por->getAuthIdentifier()]);
            }
            $mudou = ! $r->exists || $r->numero !== $numero || $r->uf !== $uf;
            $r->fill(['numero' => $numero, 'uf' => $uf]);
            if ($mudou) {
                // Número ou UF novo: a conferência anterior não vale para ele.
                $r->fill(['situacao' => 'pendente', 'conferido_em' => null, 'fonte' => null, 'conferido_via' => null, 'conferido_por' => null]);
            }
            $r->save();

            return $r;
        });

        return $this->conferir($registro, $por);
    }

    /** Consulta pelo driver. Sem resposta automática, o registro fica pendente até uma pessoa atestar. */
    public function conferir(RegistroConselho $registro, Authenticatable $por): RegistroConselho
    {
        $resposta = $this->consulta->consultar($registro->conselho, $registro->numero, $registro->uf);
        if ($resposta === null) {
            return $registro;
        }
        $registro->fill([
            'situacao' => $resposta['situacao'],
            'fonte' => mb_substr($resposta['fonte'], 0, 255),
            'conferido_em' => now(),
            'conferido_via' => $this->consulta->nome(),
            'conferido_por' => (int) $por->getAuthIdentifier(),
        ])->save();

        return $registro;
    }

    /**
     * Conferência feita por uma pessoa na consulta pública do conselho. A fonte é obrigatória e
     * ninguém confere o próprio registro.
     */
    public function atestar(RegistroConselho $registro, string $situacao, string $fonte, Authenticatable $por): RegistroConselho
    {
        if (! array_key_exists($situacao, RegistroConselho::SITUACOES) || $situacao === 'pendente') {
            throw ValidationException::withMessages(['situacao' => 'Informe a situação encontrada na consulta pública.']);
        }
        if (! preg_match('#^https?://#i', trim($fonte))) {
            throw ValidationException::withMessages(['fonte' => 'Informe o endereço da consulta pública usada na conferência.']);
        }
        if ($this->pessoa((int) $por->getAuthIdentifier()) === $this->pessoa((int) $registro->user_id)) {
            throw ValidationException::withMessages(['situacao' => 'O próprio profissional não confere o registro dele.']);
        }
        $registro->fill([
            'situacao' => $situacao,
            'fonte' => mb_substr(trim($fonte), 0, 255),
            'conferido_em' => now(),
            'conferido_via' => 'manual',
            'conferido_por' => (int) $por->getAuthIdentifier(),
        ])->save();

        return $registro;
    }
}
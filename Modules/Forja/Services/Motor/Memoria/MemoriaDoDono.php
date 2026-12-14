<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Memoria;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\RegraCliente;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\AcaoAoCliente;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\DegrausDeConfianca;
use Modules\Forja\Services\Motor\RegrasDoDono;

/**
 * A memória única do dono (US-FORJA-015, onda C): o que o gerente sabe dele, como um chefe de gabinete.
 *
 * É uma VISÃO. As regras que já existiam continuam onde estão e valem como sempre: "não cobrar" e o
 * tom por cliente ({@see RegrasDoDono}, `forja_motor_regras_cliente`) e quanto o motor faz sozinho
 * ({@see DegrausDeConfianca}). O que não tinha lugar fica em `forja_motor_memoria`: regras ditas pelo
 * dono, pessoas (quem é quem, com uma nota curta), pendências (com data) e preferências.
 *
 * Regras de casa:
 * - Cada item tem origem: "o dono disse" ou "palpite do gerente". Palpite NUNCA muda o que o motor
 *   faz: só vira regra quando o dono confirma. Palpite descartado fica guardado para não voltar.
 * - O motor aplica sozinho só o que sabe medir: "não cobrar" e tom (regras do cliente), o degrau, e o
 *   "já falei com ele" (nada que mande algo a essa pessoa por N dias). Regra em texto livre ("nunca
 *   cobrar antes das 9h") fica anotada, a tela diz que o motor ainda não aplica, e a Jana lê.
 * - Só o dono cria, muda e apaga ({@see DonoDaEmpresa::confere}). A Jana e o MCP só leem (pela
 *   conversa, intenção `memoria_ver`). A decisão do cartão, que já conferiu quem decide, grava o
 *   "já falei" e o palpite por {@see gravarJaFalei} e {@see notarRecusa}.
 * - `business_id` vem de quem chama e entra em TODA consulta. Pessoa só da própria empresa.
 * - Tabela ausente (base antiga, lane sqlite das fases anteriores) = memória vazia, nunca exceção.
 */
class MemoriaDoDono
{
    public const TABELA = 'forja_motor_memoria';

    public const REGRA = 'regra';
    public const PESSOA = 'pessoa';
    public const PENDENCIA = 'pendencia';
    public const PREFERENCIA = 'preferencia';

    public const TIPOS = [self::REGRA, self::PESSOA, self::PENDENCIA, self::PREFERENCIA];

    public const ROTULOS = [
        self::REGRA       => 'Regra',
        self::PESSOA      => 'Pessoa',
        self::PENDENCIA   => 'Pendência',
        self::PREFERENCIA => 'Preferência',
    ];

    public const DONO = 'dono';
    public const PALPITE = 'palpite';

    /** Chaves do que o motor aplica sozinho. Sem chave = anotação. */
    public const JA_FALEI = 'ja_falei';
    public const JA_FALEI_DIAS = 'ja_falei_dias';
    public const NAO_COBRAR = 'nao_cobrar';

    public const PESSOA_TIPOS = ['cliente', 'fornecedor', 'parceiro', 'funcionario'];

    public const LIMITE_TEXTO = 300;

    /** Itens por empresa (sem contar descartados): a memória não cresce sem fim. */
    public const LIMITE_ITENS = 300;

    /** O "já falei" nunca segura por mais que isso. */
    public const DIAS_MAXIMO = 90;

    /** Quantos cartões segurados o item do "já falei" guarda para mostrar o motivo. */
    public const SEGURADOS_MAXIMO = 5;

    /** Palpite "não cobrar": N recusas do mesmo cliente nestes motivos, dentro da janela. */
    public const PALPITE_RECUSAS = 2;
    public const PALPITE_JANELA_DIAS = 60;
    public const PALPITE_DESCARTE_DIAS = 90;
    public const MOTIVOS_DE_PALPITE = [DecisaoDoDono::MOTIVO_JA_FALEI, DecisaoDoDono::MOTIVO_JA_PAGOU, DecisaoDoDono::MOTIVO_BOM_PAGADOR];

    /** Palpites da conversa abertos por empresa: acima disso o dono tem fila demais para confirmar. */
    public const PALPITES_DA_CONVERSA = 30;

    public static function tabela(): bool
    {
        return Schema::hasTable(self::TABELA);
    }

    // ──────────────────────────────────────────────────────────── leitura

    /**
     * Tudo o que o gerente sabe do dono, para a seção "O que o gerente sabe de você".
     * Pendências vencidas primeiro; palpites à parte, com Confirmar e Descartar.
     *
     * @return array{instalada: bool, ja_falei_dias: int, regras: list<array<string, mixed>>, pessoas: list<array<string, mixed>>, pendencias: list<array<string, mixed>>, preferencias: list<array<string, mixed>>, palpites: list<array<string, mixed>>, total: int}
     */
    public function paraTela(int $businessId, ?CarbonImmutable $hoje = null): array
    {
        $hoje = self::dia($hoje);
        $saida = ['instalada' => self::tabela(), 'ja_falei_dias' => $this->diasJaFalei($businessId), 'regras' => [], 'pessoas' => [], 'pendencias' => [], 'preferencias' => [], 'palpites' => [], 'total' => 0];
        if ($businessId <= 0) {
            return $saida;
        }

        foreach ($this->regrasDoCliente($businessId) as $item) {
            $saida['regras'][] = $item;
        }
        foreach ($this->degrausDoDono($businessId) as $item) {
            $saida['preferencias'][] = $item;
        }
        foreach ($this->linhas($businessId) as $l) {
            $item = $this->item($l, $hoje);
            if ($item['origem'] === self::PALPITE) {
                $saida['palpites'][] = $item;

                continue;
            }
            if ($l->chave === self::JA_FALEI && $item['vencida']) {
                continue; // "já falei" que passou não vale mais e some da tela
            }
            $grupo = match ($l->tipo) {
                self::PESSOA      => 'pessoas',
                self::PENDENCIA   => 'pendencias',
                self::PREFERENCIA => 'preferencias',
                default           => 'regras',
            };
            $saida[$grupo][] = $item;
        }

        // Pendências: vencidas primeiro (a mais velha no topo), depois as datas que vêm, sem data no fim.
        usort($saida['pendencias'], static function (array $a, array $b): int {
            $da = $a['vence_em'] ?? '9999-12-31';
            $db = $b['vence_em'] ?? '9999-12-31';

            return [$a['vencida'] ? 0 : 1, $da, $a['id']] <=> [$b['vencida'] ? 0 : 1, $db, $b['id']];
        });
        $saida['total'] = count($saida['regras']) + count($saida['pessoas']) + count($saida['pendencias']) + count($saida['preferencias']) + count($saida['palpites']);

        return $saida;
    }

    /**
     * "O que você sabe de mim?" em texto, por regra. Lido também pela Jana (só leitura).
     *
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    public function paraConversa(int $businessId, ?CarbonImmutable $hoje = null): array
    {
        $m = $this->paraTela($businessId, $hoje);
        $partes = [];
        $blocos = ['regras' => 'Regras', 'pessoas' => 'Pessoas', 'pendencias' => 'Pendências', 'preferencias' => 'Preferências'];
        foreach ($blocos as $grupo => $titulo) {
            $itens = $m[$grupo];
            if ($itens === []) {
                continue;
            }
            $linhas = [];
            foreach (array_slice($itens, 0, 5) as $i) {
                $marca = $grupo === 'pendencias' && $i['vencida'] ? ' (vencida)' : '';
                $linhas[] = '- '.$i['texto'].$marca;
            }
            if (count($itens) > 5) {
                $linhas[] = '- e mais '.(count($itens) - 5).'.';
            }
            $partes[] = $titulo.":\n".implode("\n", $linhas);
        }
        if ($m['palpites'] !== []) {
            $n = count($m['palpites']);
            $partes[] = $n === 1 ? 'Tenho 1 palpite esperando você confirmar ou descartar, na tela do motor.' : 'Tenho '.$n.' palpites esperando você confirmar ou descartar, na tela do motor.';
        }
        if ($partes === []) {
            return ['Ainda não sei nada de você além do que o motor mede. Diga, por exemplo: "lembra que o João Silva é o sócio da Gráfica Alfa" ou "já falei com o João".', [['tipo' => 'memoria', 'id' => 'vazia']]];
        }

        return ["O que eu sei de você:\n\n".implode("\n\n", $partes)."\n\nPara mudar, diga \"esquece ...\" ou mexa em \"O que o gerente sabe de você\", na tela do motor.", [['tipo' => 'memoria', 'id' => 'tudo']]];
    }

    /**
     * Quantos dias o "já falei" segura: a escolha do dono ou o padrão do config.
     */
    public function diasJaFalei(int $businessId): int
    {
        $padrao = max(1, min(self::DIAS_MAXIMO, (int) config('projectmgmt.motor.silencio_ja_falei_dias', 7)));
        if ($businessId <= 0 || ! self::tabela()) {
            return $padrao;
        }
        $dados = DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('chave', self::JA_FALEI_DIAS)
            ->where('origem', self::DONO)
            ->orderByDesc('id')
            ->value('dados');
        $dias = (int) (self::json($dados)['dias'] ?? 0);

        return $dias > 0 ? min(self::DIAS_MAXIMO, $dias) : $padrao;
    }

    /**
     * Quem está em "já falei com ele" hoje. Só o que o dono disse; palpite não segura nada.
     *
     * @return array<string, array{id: int, ate: string, nome: ?string}> chave da pessoa (contato:ID | funcionario:ID)
     */
    public function pessoasEmSilencio(int $businessId, ?CarbonImmutable $hoje = null): array
    {
        if ($businessId <= 0 || ! self::tabela()) {
            return [];
        }
        $hoje = self::dia($hoje);
        $linhas = DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('chave', self::JA_FALEI)
            ->where('origem', self::DONO)
            ->whereNull('descartado_em')
            ->whereNotNull('pessoa_id')
            ->where('vence_em', '>=', $hoje->toDateString())
            ->orderBy('id')
            ->get(['id', 'pessoa_tipo', 'pessoa_id', 'pessoa_nome', 'vence_em']);

        $saida = [];
        foreach ($linhas as $l) {
            $chave = self::chavePessoa((string) $l->pessoa_tipo, (int) $l->pessoa_id);
            $ate = substr((string) $l->vence_em, 0, 10);
            if ($chave === null || (isset($saida[$chave]) && $saida[$chave]['ate'] >= $ate)) {
                continue;
            }
            $saida[$chave] = ['id' => (int) $l->id, 'ate' => $ate, 'nome' => $l->pessoa_nome !== null ? (string) $l->pessoa_nome : null];
        }

        return $saida;
    }

    /** O "já falei" que segura esta pessoa hoje, se houver. */
    public function emSilencio(int $businessId, string $pessoaTipo, int $pessoaId, ?CarbonImmutable $hoje = null): ?array
    {
        $chave = self::chavePessoa($pessoaTipo, $pessoaId);

        return $chave !== null ? ($this->pessoasEmSilencio($businessId, $hoje)[$chave] ?? null) : null;
    }

    /**
     * Pendências do dono que vencem hoje (para o resumo da manhã, em uma linha).
     *
     * @return list<string>
     */
    public function pendenciasDeHoje(int $businessId, ?CarbonImmutable $hoje = null): array
    {
        if ($businessId <= 0 || ! self::tabela()) {
            return [];
        }

        return DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('tipo', self::PENDENCIA)
            ->where('origem', self::DONO)
            ->whereNull('descartado_em')
            ->where('vence_em', self::dia($hoje)->toDateString())
            ->orderBy('id')
            ->limit(10)
            ->pluck('texto')
            ->map(static fn ($t): string => (string) $t)
            ->all();
    }

    // ──────────────────────────────────────────────────────────── escrita (só o dono)

    /**
     * O dono diz algo para o gerente lembrar.
     *
     * @param  array{tipo: string, id: int, nome: string}|null  $pessoa
     * @return array{ok: bool, mensagem: string, id?: int}
     */
    public function lembrar(int $businessId, int $userId, string $tipo, string $texto, ?array $pessoa = null, ?string $venceEm = null): array
    {
        if (! $this->eDono($businessId, $userId)) {
            return self::nao('Só o dono da empresa mexe na memória do gerente.');
        }
        if (! self::tabela()) {
            return self::nao('A memória do gerente ainda não está disponível nesta instalação.');
        }
        if (! in_array($tipo, self::TIPOS, true)) {
            return self::nao('Tipo inválido: regra, pessoa, pendência ou preferência.');
        }
        $texto = self::limpar($texto);
        if (mb_strlen($texto) < 3) {
            return self::nao('Diga o que é para lembrar.');
        }
        if (mb_strlen($texto) > self::LIMITE_TEXTO) {
            return self::nao('Cabe até '.self::LIMITE_TEXTO.' caracteres.');
        }
        $erroData = self::conferirData($venceEm);
        if ($erroData !== null) {
            return self::nao($erroData);
        }
        if ($pessoa !== null && $this->nomeDaPessoa($businessId, (string) $pessoa['tipo'], (int) $pessoa['id']) === null) {
            return self::nao('Pessoa não encontrada na sua empresa.');
        }

        $igual = DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('tipo', $tipo)
            ->whereNull('descartado_em')
            ->get(['id', 'texto'])
            ->first(fn ($l): bool => ConversaComDono::normalizar((string) $l->texto) === ConversaComDono::normalizar($texto));
        if ($igual !== null) {
            return ['ok' => true, 'mensagem' => 'Isso eu já sabia.', 'id' => (int) $igual->id];
        }
        if ($this->contar($businessId) >= self::LIMITE_ITENS) {
            return self::nao('A memória chegou a '.self::LIMITE_ITENS.' itens. Apague o que não vale mais antes de anotar outro.');
        }

        $id = $this->inserir($businessId, [
            'tipo'        => $tipo,
            'origem'      => self::DONO,
            'texto'       => $texto,
            'pessoa_tipo' => $pessoa['tipo'] ?? null,
            'pessoa_id'   => isset($pessoa['id']) ? (int) $pessoa['id'] : null,
            'pessoa_nome' => isset($pessoa['nome']) ? mb_substr((string) $pessoa['nome'], 0, 150) : null,
            'vence_em'    => $venceEm,
            'criado_por'  => $userId,
        ]);

        return ['ok' => true, 'mensagem' => 'Anotado.', 'id' => $id];
    }

    /**
     * O dono muda um item: o texto, a data (pendência; "até quando" do "já falei") ou o tipo.
     * Regra do cliente e degrau mudam nas seções deles.
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function editar(int $businessId, string $id, int $userId, ?string $texto, ?string $venceEm, ?string $tipo = null): array
    {
        if (! $this->eDono($businessId, $userId)) {
            return self::nao('Só o dono da empresa mexe na memória do gerente.');
        }
        $linha = $this->linha($businessId, $id);
        if ($linha === null) {
            return self::nao(str_starts_with($id, 'm') ? 'Item não encontrado.' : 'Esta regra muda na seção dela.');
        }
        $campos = [];
        if ($tipo !== null && $tipo !== $linha->tipo) {
            if (! in_array($tipo, self::TIPOS, true) || $linha->chave !== null) {
                return self::nao('Este item não muda de tipo.');
            }
            $campos['tipo'] = $tipo;
        }
        if ($texto !== null && $linha->chave === null) {
            $texto = self::limpar($texto);
            if (mb_strlen($texto) < 3 || mb_strlen($texto) > self::LIMITE_TEXTO) {
                return self::nao('O texto precisa ter de 3 a '.self::LIMITE_TEXTO.' caracteres.');
            }
            $campos['texto'] = $texto;
        }
        if ($venceEm !== null) { // sem data nova, a data fica como estava
            $erro = self::conferirData($venceEm);
            if ($erro !== null) {
                return self::nao($erro);
            }
            if ($linha->chave === self::JA_FALEI) {
                $limite = CarbonImmutable::now('America/Sao_Paulo')->addDays(self::DIAS_MAXIMO)->toDateString();
                if ($venceEm > $limite) {
                    return self::nao('O "já falei" segura no máximo '.self::DIAS_MAXIMO.' dias.');
                }
                $campos['texto'] = self::textoJaFalei((string) ($linha->pessoa_nome ?? 'essa pessoa'), $venceEm);
            }
            $campos['vence_em'] = $venceEm;
        }
        if ($campos === []) {
            return ['ok' => true, 'mensagem' => 'Nada mudou.'];
        }
        $campos['updated_at'] = now();
        DB::table(self::TABELA)->where('business_id', $businessId)->where('id', (int) $linha->id)->update($campos);

        return ['ok' => true, 'mensagem' => 'Mudado.'];
    }

    /**
     * O dono apaga um item. Palpite apagado fica guardado como descartado (para não voltar).
     * "Não cobrar" e tom saem da regra do cliente, como em "Suas regras por cliente".
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function apagar(int $businessId, string $id, int $userId): array
    {
        if (! $this->eDono($businessId, $userId)) {
            return self::nao('Só o dono da empresa mexe na memória do gerente.');
        }
        if (preg_match('/^rc(\d+)$/', $id, $m) === 1) {
            try {
                app(RegrasDoDono::class)->remover($businessId, (int) $m[1]);
            } catch (\Throwable) {
                return self::nao('Regra não encontrada.');
            }

            return ['ok' => true, 'mensagem' => 'Regra tirada. O motor volta a propor para este cliente.'];
        }
        $linha = $this->linha($businessId, $id);
        if ($linha === null) {
            return self::nao(str_starts_with($id, 'dg') ? 'Quanto o motor faz sozinho muda em "Quanto o motor faz sozinho".' : 'Item não encontrado.');
        }
        if ($linha->origem === self::PALPITE) {
            return $this->descartar($businessId, $id, $userId);
        }
        DB::table(self::TABELA)->where('business_id', $businessId)->where('id', (int) $linha->id)->delete();
        Log::info('forja.motor.memoria.apagada', ['business_id' => $businessId, 'item' => (int) $linha->id, 'tipo' => $linha->tipo, 'user_id' => $userId]);

        return ['ok' => true, 'mensagem' => $linha->chave === self::JA_FALEI ? 'Apagado. O motor volta a propor para essa pessoa.' : 'Apagado.'];
    }

    /**
     * O dono confirma um palpite: só aí ele vira regra. "Não cobrar" vira a regra do cliente de sempre,
     * com origem "o dono disse"; o palpite sai da lista.
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function confirmar(int $businessId, string $id, int $userId): array
    {
        if (! $this->eDono($businessId, $userId)) {
            return self::nao('Só o dono da empresa confirma um palpite do gerente.');
        }
        $linha = $this->linha($businessId, $id);
        if ($linha === null || $linha->origem !== self::PALPITE || $linha->descartado_em !== null) {
            return self::nao('Palpite não encontrado.');
        }
        if ($linha->chave === self::NAO_COBRAR) {
            try {
                app(RegrasDoDono::class)->salvar($businessId, (int) $linha->pessoa_id, RegraCliente::NAO_COBRAR, null, $userId);
            } catch (\InvalidArgumentException|\DomainException $e) {
                return self::nao($e->getMessage());
            }
            DB::table(self::TABELA)->where('business_id', $businessId)->where('id', (int) $linha->id)->delete();

            return ['ok' => true, 'mensagem' => 'Confirmado: o motor não cobra mais '.((string) ($linha->pessoa_nome ?? 'este cliente')).'.'];
        }
        DB::table(self::TABELA)->where('business_id', $businessId)->where('id', (int) $linha->id)->update([
            'origem' => self::DONO, 'confirmado_por' => $userId, 'confirmado_em' => now(), 'updated_at' => now(),
        ]);

        return ['ok' => true, 'mensagem' => 'Confirmado.'];
    }

    /** @return array{ok: bool, mensagem: string} */
    public function descartar(int $businessId, string $id, int $userId): array
    {
        if (! $this->eDono($businessId, $userId)) {
            return self::nao('Só o dono da empresa descarta um palpite do gerente.');
        }
        $linha = $this->linha($businessId, $id);
        if ($linha === null || $linha->origem !== self::PALPITE) {
            return self::nao('Palpite não encontrado.');
        }
        DB::table(self::TABELA)->where('business_id', $businessId)->where('id', (int) $linha->id)->update(['descartado_em' => now(), 'updated_at' => now()]);

        return ['ok' => true, 'mensagem' => 'Descartado. O gerente não sugere isso de novo tão cedo.'];
    }

    /**
     * O dono diz "já falei com ele": nada que mande algo a essa pessoa por N dias.
     *
     * @param  array{tipo: string, id: int, nome?: ?string}  $pessoa
     * @return array{ok: bool, mensagem: string, id?: int, ate?: string}
     */
    public function jaFalei(int $businessId, int $userId, array $pessoa, ?int $dias = null, ?CarbonImmutable $hoje = null): array
    {
        if (! $this->eDono($businessId, $userId)) {
            return self::nao('Só o dono da empresa marca "já falei com ele".');
        }
        $nome = $this->nomeDaPessoa($businessId, (string) $pessoa['tipo'], (int) $pessoa['id']);
        if ($nome === null) {
            return self::nao('Pessoa não encontrada na sua empresa.');
        }
        $r = $this->gravarJaFalei($businessId, (string) $pessoa['tipo'], (int) $pessoa['id'], $nome, $dias, $userId, $hoje);
        if ($r === null) {
            return self::nao('A memória do gerente ainda não está disponível nesta instalação.');
        }

        return ['ok' => true, 'mensagem' => sprintf('Certo: não proponho nada para %s até %s.', $nome, CarbonImmutable::parse($r['ate'])->format('d/m')), 'id' => $r['id'], 'ate' => $r['ate']];
    }

    /**
     * Grava (ou estica) o "já falei". Sem conferir o dono: quem chama já conferiu (a decisão do
     * cartão, {@see jaFalei}). Pessoa de outra empresa não passa: o nome vem do cadastro desta.
     *
     * @return array{id: int, ate: string}|null null = tabela ausente ou pessoa inválida
     */
    public function gravarJaFalei(int $businessId, string $pessoaTipo, int $pessoaId, ?string $nome, ?int $dias, ?int $userId, ?CarbonImmutable $hoje = null): ?array
    {
        if ($businessId <= 0 || ! self::tabela() || self::chavePessoa($pessoaTipo, $pessoaId) === null) {
            return null;
        }
        $nome ??= $this->nomeDaPessoa($businessId, $pessoaTipo, $pessoaId);
        if ($nome === null) {
            return null;
        }
        $dias = max(1, min(self::DIAS_MAXIMO, $dias ?? $this->diasJaFalei($businessId)));
        $ate = self::dia($hoje)->addDays($dias)->toDateString();

        // Um "já falei" por pessoa: dizer de novo estica o prazo (nunca encurta sem o dono editar).
        $chave = self::chavePessoa($pessoaTipo, $pessoaId);
        $existente = DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('chave', self::JA_FALEI)
            ->where('origem', self::DONO)
            ->whereNotNull('pessoa_id')
            ->orderByDesc('id')
            ->get(['id', 'pessoa_tipo', 'pessoa_id', 'vence_em'])
            ->first(fn ($l): bool => self::chavePessoa((string) $l->pessoa_tipo, (int) $l->pessoa_id) === $chave);
        if ($existente !== null) {
            $ate = max($ate, substr((string) $existente->vence_em, 0, 10));
            DB::table(self::TABELA)->where('business_id', $businessId)->where('id', (int) $existente->id)->update([
                'vence_em' => $ate, 'texto' => self::textoJaFalei($nome, $ate), 'pessoa_nome' => mb_substr($nome, 0, 150), 'updated_at' => now(),
            ]);

            return ['id' => (int) $existente->id, 'ate' => $ate];
        }
        $id = $this->inserir($businessId, [
            'tipo'        => self::REGRA,
            'origem'      => self::DONO,
            'chave'       => self::JA_FALEI,
            'texto'       => self::textoJaFalei($nome, $ate),
            'pessoa_tipo' => $pessoaTipo,
            'pessoa_id'   => $pessoaId,
            'pessoa_nome' => mb_substr($nome, 0, 150),
            'vence_em'    => $ate,
            'criado_por'  => $userId,
        ]);

        return ['id' => $id, 'ate' => $ate];
    }

    /**
     * O dono escolhe por quantos dias o "já falei" segura (padrão do config).
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function mudarDiasJaFalei(int $businessId, int $dias, int $userId): array
    {
        if (! $this->eDono($businessId, $userId)) {
            return self::nao('Só o dono da empresa muda isso.');
        }
        if (! self::tabela()) {
            return self::nao('A memória do gerente ainda não está disponível nesta instalação.');
        }
        if ($dias < 1 || $dias > self::DIAS_MAXIMO) {
            return self::nao('Escolha de 1 a '.self::DIAS_MAXIMO.' dias.');
        }
        $texto = sprintf('Quando digo "já falei com ele", o gerente segura tudo para essa pessoa por %d %s.', $dias, $dias === 1 ? 'dia' : 'dias');
        $id = DB::table(self::TABELA)->where('business_id', $businessId)->where('chave', self::JA_FALEI_DIAS)->value('id');
        if ($id !== null) {
            DB::table(self::TABELA)->where('business_id', $businessId)->where('id', (int) $id)->update([
                'texto' => $texto, 'origem' => self::DONO, 'dados' => json_encode(['dias' => $dias]), 'updated_at' => now(),
            ]);
        } else {
            $this->inserir($businessId, ['tipo' => self::PREFERENCIA, 'origem' => self::DONO, 'chave' => self::JA_FALEI_DIAS, 'texto' => $texto, 'dados' => ['dias' => $dias], 'criado_por' => $userId]);
        }

        return ['ok' => true, 'mensagem' => sprintf('Pronto: "já falei" segura por %d %s.', $dias, $dias === 1 ? 'dia' : 'dias')];
    }

    // ──────────────────────────────────────────────────────────── o motor usa

    /**
     * Guarda no "já falei" o cartão que deixou de aparecer por causa dele: é o motivo que o dono vê.
     */
    public function anotarSegurado(int $businessId, int $itemId, string $acaoTipo, string $titulo, ?CarbonImmutable $hoje = null): void
    {
        if ($businessId <= 0 || $itemId <= 0 || ! self::tabela()) {
            return;
        }
        $dadosAtuais = DB::table(self::TABELA)->where('business_id', $businessId)->where('id', $itemId)->value('dados');
        $dados = self::json($dadosAtuais);
        $segurados = array_values(array_filter((array) ($dados['segurados'] ?? []), 'is_array'));
        $dia = self::dia($hoje)->toDateString();
        foreach ($segurados as $s) {
            if (($s['acao'] ?? null) === $acaoTipo && ($s['titulo'] ?? null) === $titulo) {
                return; // já anotado: o ciclo de 15 em 15 min não reescreve a mesma linha
            }
        }
        array_unshift($segurados, ['acao' => $acaoTipo, 'titulo' => mb_substr($titulo, 0, 150), 'em' => $dia]);
        $dados['segurados'] = array_slice($segurados, 0, self::SEGURADOS_MAXIMO);
        $dados['segurados_total'] = (int) ($dados['segurados_total'] ?? 0) + 1;
        DB::table(self::TABELA)->where('business_id', $businessId)->where('id', $itemId)->update(['dados' => json_encode($dados), 'updated_at' => now()]);
    }

    /**
     * Depois de uma recusa: se o dono já recusou cobrar o mesmo cliente outras vezes por "já falei",
     * "já pagou" ou "bom pagador", o gerente anota o PALPITE "não cobrar este cliente?". Palpite não
     * muda nada no motor: espera o dono confirmar ou descartar.
     *
     * @return int|null id do palpite criado
     */
    public function notarRecusa(int $businessId, Tarefa $tarefa, string $motivo, ?CarbonImmutable $hoje = null): ?int
    {
        if ($businessId <= 0 || ! self::tabela() || ! in_array($motivo, self::MOTIVOS_DE_PALPITE, true)) {
            return null;
        }
        $e = (array) $tarefa->explicacao;
        $cliente = (int) ($e['cliente_id'] ?? 0);
        if ($cliente <= 0 || ! in_array((string) $tarefa->acao_tipo, RegrasDoDono::ACOES_DE_COBRANCA, true) || RegrasDoDono::naoCobrar($businessId, $cliente)) {
            return null;
        }
        $hoje = self::dia($hoje);

        $anteriores = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::RECUSADA)
            ->whereIn('acao_tipo', RegrasDoDono::ACOES_DE_COBRANCA)
            ->where('decidida_em', '>=', $hoje->subDays(self::PALPITE_JANELA_DIAS)->toDateTimeString())
            ->where('id', '<>', (int) $tarefa->id)
            ->limit(500)
            ->get(['id', 'explicacao'])
            ->filter(static function (Tarefa $t) use ($cliente): bool {
                $x = (array) $t->explicacao;

                return (int) ($x['cliente_id'] ?? 0) === $cliente && in_array($x['recusa']['tipo'] ?? null, self::MOTIVOS_DE_PALPITE, true);
            })
            ->count();
        if ($anteriores + 1 < self::PALPITE_RECUSAS) {
            return null;
        }

        $jaTem = DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('origem', self::PALPITE)
            ->where('chave', self::NAO_COBRAR)
            ->where('pessoa_tipo', 'cliente')
            ->where('pessoa_id', $cliente)
            ->where(function ($q) use ($hoje): void {
                $q->whereNull('descartado_em')->orWhere('descartado_em', '>=', $hoje->subDays(self::PALPITE_DESCARTE_DIAS)->toDateTimeString());
            })
            ->exists();
        if ($jaTem) {
            return null;
        }
        $nome = $this->nomeDaPessoa($businessId, 'cliente', $cliente) ?? (string) ($e['cliente'] ?? 'este cliente');

        return $this->inserir($businessId, [
            'tipo'        => self::REGRA,
            'origem'      => self::PALPITE,
            'chave'       => self::NAO_COBRAR,
            'texto'       => sprintf('Você recusou cobrar %s %d vezes em %d dias. Não cobrar este cliente?', $nome, $anteriores + 1, self::PALPITE_JANELA_DIAS),
            'pessoa_tipo' => 'cliente',
            'pessoa_id'   => $cliente,
            'pessoa_nome' => mb_substr($nome, 0, 150),
            'dados'       => ['tarefa_origem' => (int) $tarefa->id],
        ]);
    }

    /**
     * O que a IA tirou da conversa da Jana com o dono entra como PALPITE. O que ele já sabe, já
     * confirmou ou já descartou não entra de novo. Quem chama já conferiu que é o dono.
     *
     * @return bool false = não coube aqui (tabela ausente, texto longo ou fila cheia)
     */
    public function guardarPalpiteDaConversa(int $businessId, string $texto, string $categoria, int $conversaId): bool
    {
        $texto = self::limpar($texto);
        if ($businessId <= 0 || ! self::tabela() || mb_strlen($texto) < 3 || mb_strlen($texto) > self::LIMITE_TEXTO) {
            return false;
        }
        // Descartado entra na conta de propósito: palpite recusado não volta pela conversa.
        $sabido = DB::table(self::TABELA)->where('business_id', $businessId)->pluck('texto')
            ->contains(fn ($t): bool => ConversaComDono::normalizar((string) $t) === ConversaComDono::normalizar($texto));
        if ($sabido) {
            return true;
        }
        $abertos = DB::table(self::TABELA)->where('business_id', $businessId)->where('origem', self::PALPITE)->whereNull('descartado_em')->count();
        if ($abertos >= self::PALPITES_DA_CONVERSA || $this->contar($businessId) >= self::LIMITE_ITENS) {
            return false;
        }
        $this->inserir($businessId, [
            'tipo'   => match ($categoria) {
                'restricao'     => self::REGRA,
                'acao_pendente' => self::PENDENCIA,
                default         => self::PREFERENCIA,
            },
            'origem' => self::PALPITE,
            'texto'  => $texto,
            'dados'  => ['de' => 'conversa', 'categoria' => $categoria, 'conversa_id' => $conversaId],
        ]);

        return true;
    }

    // ──────────────────────────────────────────────────────────── utilidades públicas

    /**
     * A ação manda algo a uma pessoa (cobrança, lembrete, aviso ao cliente, recado a fornecedor,
     * funcionário ou parceiro)? É nelas que o "já falei" vale. Ação interna não.
     */
    public static function falaComPessoa(string $acaoTipo): bool
    {
        if (in_array($acaoTipo, RegrasDoDono::ACOES_DE_COBRANCA, true)) {
            return true;
        }
        $classe = ExecutorDeAcoes::ACOES[$acaoTipo] ?? null;

        return $classe !== null && ($classe === MensagemAPessoaAcao::class || is_subclass_of($classe, AcaoAoCliente::class));
    }

    /**
     * A pessoa para quem o cartão manda algo: o cliente da explicação ou o destinatário do recado.
     *
     * @param  array<string, mixed>  $explicacao
     * @return array{tipo: string, id: int, nome: ?string}|null
     */
    public static function pessoaDoCartao(string $acaoTipo, array $explicacao): ?array
    {
        if ($acaoTipo === MensagemAPessoaAcao::ACAO) {
            $d = (array) ($explicacao['destinatario'] ?? []);
            $tipo = (string) ($d['tipo'] ?? '');
            $id = (int) ($d['id'] ?? 0);

            return in_array($tipo, self::PESSOA_TIPOS, true) && $id > 0 ? ['tipo' => $tipo, 'id' => $id, 'nome' => isset($d['nome']) ? (string) $d['nome'] : null] : null;
        }
        $cliente = (int) ($explicacao['cliente_id'] ?? 0);

        return $cliente > 0 ? ['tipo' => 'cliente', 'id' => $cliente, 'nome' => isset($explicacao['cliente']) ? (string) $explicacao['cliente'] : null] : null;
    }

    /** Cliente, fornecedor e parceiro são contatos (a mesma pessoa pode ser os dois); funcionário é usuário. */
    public static function chavePessoa(string $tipo, int $id): ?string
    {
        if ($id <= 0 || ! in_array($tipo, self::PESSOA_TIPOS, true)) {
            return null;
        }

        return ($tipo === 'funcionario' ? 'funcionario:' : 'contato:').$id;
    }

    public static function textoJaFalei(string $nome, string $ate): string
    {
        return sprintf('Já falei com %s: nada do motor para essa pessoa até %s.', $nome, CarbonImmutable::parse($ate)->format('d/m/Y'));
    }

    // ──────────────────────────────────────────────────────────── interno

    private function eDono(int $businessId, int $userId): bool
    {
        return $businessId > 0 && $userId > 0 && app(DonoDaEmpresa::class)->confere($businessId, $userId);
    }

    /** @return \Illuminate\Support\Collection<int, \stdClass> */
    private function linhas(int $businessId): \Illuminate\Support\Collection
    {
        if (! self::tabela()) {
            return collect();
        }

        return DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->whereNull('descartado_em')
            ->orderBy('tipo')
            ->orderByDesc('id')
            ->limit(self::LIMITE_ITENS)
            ->get();
    }

    private function linha(int $businessId, string $id): ?object
    {
        if (preg_match('/^m(\d+)$/', $id, $m) !== 1 || ! self::tabela()) {
            return null;
        }

        return DB::table(self::TABELA)->where('business_id', $businessId)->where('id', (int) $m[1])->first();
    }

    private function contar(int $businessId): int
    {
        return DB::table(self::TABELA)->where('business_id', $businessId)->whereNull('descartado_em')->count();
    }

    /** @param  array<string, mixed>  $campos */
    private function inserir(int $businessId, array $campos): int
    {
        if (isset($campos['dados']) && is_array($campos['dados'])) {
            $campos['dados'] = json_encode($campos['dados']);
        }

        return (int) DB::table(self::TABELA)->insertGetId($campos + ['business_id' => $businessId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, mixed> */
    private function item(object $l, CarbonImmutable $hoje): array
    {
        $vence = $l->vence_em !== null ? substr((string) $l->vence_em, 0, 10) : null;
        $dados = self::json($l->dados);
        $aplica = in_array($l->chave, [self::JA_FALEI, self::JA_FALEI_DIAS], true);

        return [
            'id'            => 'm'.$l->id,
            'tipo'          => (string) $l->tipo,
            'origem'        => (string) $l->origem,
            'chave'         => $l->chave !== null ? (string) $l->chave : null,
            'texto'         => (string) $l->texto,
            // Só o que o motor sabe aplicar muda o que ele faz; o resto é anotação (a Jana lê).
            'vale_no_motor' => $l->origem === self::DONO && $aplica,
            'editavel'      => $l->origem === self::DONO && $l->chave !== self::JA_FALEI_DIAS,
            'apagavel'      => true,
            'vence_em'      => $vence,
            'vencida'       => $vence !== null && $vence < $hoje->toDateString(),
            'hoje'          => $vence !== null && $vence === $hoje->toDateString(),
            'pessoa'        => $l->pessoa_id !== null ? ['tipo' => (string) $l->pessoa_tipo, 'id' => (int) $l->pessoa_id, 'nome' => (string) ($l->pessoa_nome ?? '')] : null,
            'segurados'     => array_values(array_filter((array) ($dados['segurados'] ?? []), 'is_array')),
            'segurados_total' => (int) ($dados['segurados_total'] ?? 0),
            'criada_em'     => $l->created_at !== null ? CarbonImmutable::parse((string) $l->created_at)->toIso8601String() : null,
        ];
    }

    /** "Não cobrar" e tom, da regra do cliente que já existe: o dono disse, o motor aplica. */
    private function regrasDoCliente(int $businessId): array
    {
        $saida = [];
        foreach (app(RegrasDoDono::class)->lista($businessId) as $r) {
            $texto = $r['tipo'] === RegraCliente::NAO_COBRAR
                ? 'Não cobrar '.$r['cliente'].'.'
                : 'Tom '.($r['valor'] === 'amigavel' ? 'amigável' : 'formal').' nas mensagens para '.$r['cliente'].'.';
            $saida[] = [
                'id' => 'rc'.$r['id'], 'tipo' => self::REGRA, 'origem' => self::DONO, 'chave' => (string) $r['tipo'], 'texto' => $texto,
                'vale_no_motor' => true, 'editavel' => false, 'apagavel' => true, 'vence_em' => null, 'vencida' => false, 'hoje' => false,
                'pessoa' => ['tipo' => 'cliente', 'id' => (int) $r['contato_id'], 'nome' => (string) $r['cliente']], 'segurados' => [], 'segurados_total' => 0,
                'criada_em' => $r['criada_em'],
            ];
        }

        return $saida;
    }

    /** O degrau que o dono escolheu (só os que ele mudou do padrão "eu aprovo cada um"). */
    private function degrausDoDono(int $businessId): array
    {
        if (! DegrausDeConfianca::tabela()) {
            return [];
        }
        $saida = [];
        $linhas = Degrau::query()->where('business_id', $businessId)->where('degrau', '<>', Degrau::CADA_UM)->orderBy('acao')->get(['acao', 'degrau', 'updated_at']);
        foreach ($linhas as $d) {
            $saida[] = [
                'id' => 'dg'.$d->acao, 'tipo' => self::PREFERENCIA, 'origem' => self::DONO, 'chave' => 'degrau',
                'texto' => DegrausDeConfianca::rotulo((string) $d->acao).': '.mb_strtolower(Degrau::ROTULOS[$d->degrau] ?? (string) $d->degrau).'.',
                'vale_no_motor' => true, 'editavel' => false, 'apagavel' => false, 'vence_em' => null, 'vencida' => false, 'hoje' => false,
                'pessoa' => null, 'segurados' => [], 'segurados_total' => 0, 'criada_em' => $d->updated_at?->toIso8601String(),
            ];
        }

        return $saida;
    }

    /** O nome da pessoa no cadastro DESTA empresa (null = não existe aqui). */
    public function nomeDaPessoa(int $businessId, string $tipo, int $id): ?string
    {
        if ($businessId <= 0 || $id <= 0 || ! in_array($tipo, self::PESSOA_TIPOS, true)) {
            return null;
        }
        $tabela = $tipo === 'funcionario' ? 'users' : 'contacts';
        if (! Schema::hasTable($tabela)) {
            return null;
        }
        $q = DB::table($tabela)->where('business_id', $businessId)->where('id', $id);
        if (Schema::hasColumn($tabela, 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($tabela === 'users') {
            $u = $q->first(Schema::hasColumn('users', 'last_name') ? ['first_name', 'last_name'] : ['first_name']);
            $nome = $u !== null ? trim(((string) ($u->first_name ?? '')).' '.((string) ($u->last_name ?? ''))) : '';

            return $u !== null ? ($nome !== '' ? $nome : 'Funcionário #'.$id) : null;
        }
        $nome = $q->value('name');

        return $nome !== null ? (trim((string) $nome) !== '' ? trim((string) $nome) : 'Contato #'.$id) : null;
    }

    private static function conferirData(?string $data): ?string
    {
        if ($data === null) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) !== 1 || ! checkdate((int) substr($data, 5, 2), (int) substr($data, 8, 2), (int) substr($data, 0, 4))) {
            return 'Data inválida.';
        }

        return null;
    }

    private static function limpar(string $texto): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    private static function dia(?CarbonImmutable $hoje): CarbonImmutable
    {
        return ($hoje ?? CarbonImmutable::now('America/Sao_Paulo'))->setTimezone('America/Sao_Paulo')->startOfDay();
    }

    /** @return array<string, mixed> */
    private static function json(mixed $valor): array
    {
        if (is_array($valor)) {
            return $valor;
        }
        $d = is_string($valor) && $valor !== '' ? json_decode($valor, true) : null;

        return is_array($d) ? $d : [];
    }

    /** @return array{ok: bool, mensagem: string} */
    private static function nao(string $mensagem): array
    {
        return ['ok' => false, 'mensagem' => $mensagem];
    }
}

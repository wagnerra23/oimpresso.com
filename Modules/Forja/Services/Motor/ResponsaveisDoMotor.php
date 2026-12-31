<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Services\Acesso\ContasDaPessoa;
use App\Support\Plataforma\PlanoDaJana;
use App\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Responsavel;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Quem responde por cada área das tarefas do motor (ADR 0506, UC-MOTOR-500 a 506).
 *
 * - Toda tarefa tem uma área, tirada do tipo da ação ({@see self::AREAS}). Tipo sem área cai em
 *   `dono`, que fica sempre com o dono (fecha por padrão).
 * - O dono escolhe uma pessoa da própria empresa por área ({@see self::definir}). Sem escolha, a área
 *   fica com o dono, como era antes.
 * - Delegar é do Jana Pro ([W] 2026-12-21). Sem o Pro ninguém além do dono responde por área, e
 *   escolher alguém é recusado; as escolhas já feitas ficam guardadas e voltam a valer com o Pro.
 * - O dono (`Admin#<empresa>`) e o superadmin veem e decidem tudo. O responsável vê e decide só as
 *   tarefas das áreas dele. Configurar (responsáveis, degraus, regras, chave de envio, lote) continua
 *   só com o dono: isso segue em `MotorController::empresaDoDono`.
 *
 * Tier 0 (ADR 0093): `businessId` vem de quem chama e entra em toda consulta, além do escopo global.
 */
final class ResponsaveisDoMotor
{
    public const SO_NO_PRO = 'Passar uma área para outra pessoa faz parte do Jana Pro.';

    public function __construct(private readonly PlanoDaJana $plano) {}

    public const DONO = 'dono';

    /** As áreas que podem ir para outra pessoa, na ordem da tela. */
    public const ROTULOS = [
        'financeiro' => 'Financeiro',
        'fiscal'     => 'Fiscal',
        'producao'   => 'Produção',
        'compras'    => 'Compras',
        'comercial'  => 'Comercial',
        'pessoas'    => 'Pessoas',
    ];

    /** O que cada área traz, para o dono saber o que está passando (Ajustes › Quem responde). */
    public const DESCRICOES = [
        'financeiro' => 'Cobrança, lembrete de vencimento, boleto da mensalidade, extrato e furo de caixa',
        'fiscal'     => 'Nota recusada, manifestação, certificado e NFS-e da mensalidade',
        'producao'   => 'OS atrasada, arte esperando o cliente, instalação e refugo',
        'compras'    => 'Fornecedor atrasado e reposição de estoque',
        'comercial'  => 'Orçamento parado, cliente sumido, WhatsApp e e-mail sem resposta',
        'pessoas'    => 'Ponto, férias e licenças',
    ];

    /**
     * Tipo da ação => área. Dinheiro que sai, preço, margem, meta de venda e o que o dono pediu na
     * conversa ficam em `dono` e não vão para ninguém (ADR 0506 item 5). Tipo novo precisa entrar
     * aqui: o teste da área confere todo `const ACAO` do motor.
     */
    public const AREAS = [
        'cobrar_cliente'              => 'financeiro',
        'lembrar_antes_vencimento'    => 'financeiro',
        'lembrar_titulo_grande'       => 'financeiro',
        'conciliar_extrato'           => 'financeiro',
        'revisar_furo_caixa'          => 'financeiro',
        'resolver_boleto_mensalidade' => 'financeiro',
        'corrigir_nfe_rejeitada'      => 'fiscal',
        'manifestar_nota_recebida'    => 'fiscal',
        'renovar_certificado'         => 'fiscal',
        'emitir_nfse_mensalidade'     => 'fiscal',
        'avisar_atraso_os'            => 'producao',
        'cobrar_aprovacao_arte'       => 'producao',
        'confirmar_instalacao'        => 'producao',
        'revisar_refugo'              => 'producao',
        'cobrar_fornecedor_atraso'    => 'compras',
        'repor_estoque'               => 'compras',
        'lembrar_orcamento'           => 'comercial',
        'cobrar_aprovacao_oficina'    => 'comercial',
        'reativar_cliente'            => 'comercial',
        'retomar_negocio'             => 'comercial',
        'responder_whatsapp'          => 'comercial',
        'responder_email'             => 'comercial',
        'atender_cliente_insatisfeito' => 'comercial',
        'ajustar_ponto'               => 'pessoas',
        'programar_ferias'            => 'pessoas',
        'decidir_intercorrencia'      => 'pessoas',
        'decidir_marcacao_celular'    => 'pessoas',
        'decidir_licenca'             => 'pessoas',
        'aprovar_pagamento'           => self::DONO,
        'pagar_conta_vencendo'        => self::DONO,
        'revisar_preco_produto'       => self::DONO,
        'revisar_margem_orcamento'    => self::DONO,
        'revisar_vendas_mes'          => self::DONO,
        'mensagem_a_pessoa'           => self::DONO,
        'orcamento_pela_conversa'     => self::DONO,
    ];

    public static function area(string $acaoTipo): string
    {
        return self::AREAS[$acaoTipo] ?? self::DONO;
    }

    /** Dono da empresa (papel `Admin#<empresa>`) ou superadmin: a mesma regra da tela do motor. */
    public function ehDono(int $businessId, ?Authenticatable $user): bool
    {
        if ($businessId <= 0 || $user === null) {
            return false;
        }
        if (method_exists($user, 'hasRole') && $user->hasRole('Admin#'.$businessId)) {
            return true;
        }

        return method_exists($user, 'can') && $user->can('superadmin');
    }

    /**
     * As áreas que esta pessoa responde nesta empresa (sem as do dono).
     *
     * @return list<string>
     */
    public function areasDe(int $businessId, int $userId): array
    {
        if ($businessId <= 0 || $userId <= 0 || ! Schema::hasTable('forja_motor_responsaveis') || ! $this->plano->ehPro($businessId)) {
            return [];
        }

        return Responsavel::query()
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->orderBy('area')
            ->pluck('area')
            ->map(static fn ($a): string => (string) $a)
            ->filter(static fn (string $a): bool => isset(self::ROTULOS[$a]) && self::alcanca($businessId, $a, $userId))
            ->values()
            ->all();
    }

    /**
     * Os tipos de tarefa destas áreas (as chaves de {@see AREAS}). Nunca traz os do dono.
     *
     * @param  list<string>  $areas
     * @return list<string>
     */
    public static function acoesDas(array $areas): array
    {
        return array_keys(array_filter(
            self::AREAS,
            static fn (string $area): bool => $area !== self::DONO && in_array($area, $areas, true),
        ));
    }

    /** Dono, ou alguém que responde por pelo menos uma área: pode abrir os cartões. */
    public function veCartoes(int $businessId, ?Authenticatable $user): bool
    {
        return $this->ehDono($businessId, $user)
            || ($user !== null && $this->areasDe($businessId, (int) $user->getAuthIdentifier()) !== []);
    }

    /** Pode ver e decidir esta tarefa: o dono sempre; o responsável só a da área dele. */
    public function podeDecidir(int $businessId, ?Authenticatable $user, Tarefa $tarefa): bool
    {
        if ((int) $tarefa->business_id !== $businessId) {
            return false;
        }
        if ($this->ehDono($businessId, $user)) {
            return true;
        }
        // O dono tinha pegado para si (até a ADR 0516): a pessoa da área não decide mais esta.
        if ($tarefa->com_o_dono_em !== null) {
            return false;
        }
        $area = self::area((string) $tarefa->acao_tipo);

        return $user !== null && $area !== self::DONO
            && in_array($area, $this->areasDe($businessId, (int) $user->getAuthIdentifier()), true);
    }

    /**
     * Quem responde por cada área nesta empresa (`null` = o dono).
     *
     * @return array<string, int|null>
     */
    public function lista(int $businessId): array
    {
        $lista = array_fill_keys(array_keys(self::ROTULOS), null);
        if ($businessId <= 0 || ! Schema::hasTable('forja_motor_responsaveis')) {
            return $lista;
        }
        foreach (Responsavel::query()->where('business_id', $businessId)->get() as $r) {
            if (array_key_exists((string) $r->area, $lista) && self::alcanca($businessId, (string) $r->area, (int) $r->user_id)) {
                $lista[(string) $r->area] = (int) $r->user_id;
            }
        }

        return $lista;
    }

    /** A área do financeiro é das contas da empresa inteira: enquanto a pessoa só vê parte delas, fica com o dono (US-FIN-102). */
    private static function alcanca(int $businessId, string $area, int $userId): bool
    {
        return $area !== 'financeiro' || ! ContasDaPessoa::limitada($businessId, User::withTrashed()->find($userId));
    }

    /** Horas que uma tarefa fica com quem responde antes de voltar ao dono (decisão do protótipo, #12888). */
    public const HORAS_ATE_VOLTAR = 24;

    /**
     * Quem segura cada área agora: só no Pro, e só gente que ainda está na empresa. `$menos` é quem
     * está olhando: a área que ele mesmo responde é dele, não da equipe.
     *
     * @return array<string, array{id: int, nome: string}>
     */
    private function quemSegura(int $businessId, ?int $menos = null): array
    {
        $quem = array_filter($this->lista($businessId), static fn (?int $u): bool => $u !== null && $u !== $menos);
        if ($quem === [] || ! $this->plano->ehPro($businessId)) {
            return [];
        }
        $nomes = [];
        foreach (DB::table('users')->where('business_id', $businessId)->whereIn('id', array_values($quem))->get(['id', 'first_name']) as $u) {
            $nomes[(int) $u->id] = trim((string) $u->first_name) !== '' ? trim((string) $u->first_name) : 'Usuário '.$u->id;
        }
        $segura = [];
        foreach ($quem as $area => $userId) {
            // Gente que saiu da empresa não segura tarefa: ela fica com o dono.
            if (isset($nomes[$userId])) {
                $segura[$area] = ['id' => $userId, 'nome' => $nomes[$userId]];
            }
        }

        return $segura;
    }

    /**
     * Tira da consulta as decisões que estão com outra pessoa (ADR 0516): a Jana mostra ao dono só o que
     * é dele, o que voltou depois de {@see HORAS_ATE_VOLTAR} e o que ele já tinha pegado.
     *
     * @param  Builder<Tarefa>  $consulta
     * @return Builder<Tarefa>
     */
    public function soAsDoDono(Builder $consulta, int $businessId, int $donoId, \DateTimeInterface $agora): Builder
    {
        $acoes = self::acoesDas(array_keys($this->quemSegura($businessId, $donoId)));
        if ($acoes === []) {
            return $consulta;
        }
        $limite = \Carbon\CarbonImmutable::instance($agora)->subHours(self::HORAS_ATE_VOLTAR);

        return $consulta->where(static fn (Builder $q) => $q
            ->whereNotIn('acao_tipo', $acoes)
            ->orWhereNotNull('com_o_dono_em')
            ->orWhere('created_at', '<=', $limite));
    }

    /**
     * Quem responde por alguma área, fora quem está olhando: o que essas pessoas decidiram fica na Jana delas.
     *
     * @return list<int>
     */
    public function pessoasDaEquipe(int $businessId, int $donoId): array
    {
        return array_values(array_unique(array_column($this->quemSegura($businessId, $donoId), 'id')));
    }

    /**
     * Com quem está cada tarefa da lista do dono (UC-JUNICA-86). Só no Pro, e só áreas com alguém:
     * a chave é o id da tarefa; `voltou` quando passou {@see HORAS_ATE_VOLTAR} sem resposta. Tarefa
     * do dono, de área sem ninguém ou de empresa sem o Pro não entra.
     *
     * @param  iterable<Tarefa>  $tarefas
     * `pegou` quando o dono a tinha tirado da pessoa (o "Decidir eu mesmo" saiu na ADR 0516; as já pegadas seguem dele).
     *
     * @return array<int, array{nome: string, voltou: bool, pegou: bool}>
     */
    public function comQuemEsta(int $businessId, iterable $tarefas, \DateTimeInterface $agora, ?int $donoId = null): array
    {
        $quem = $this->quemSegura($businessId, $donoId);
        if ($quem === []) {
            return [];
        }
        $limite = \Carbon\CarbonImmutable::instance($agora)->subHours(self::HORAS_ATE_VOLTAR);
        $com = [];
        foreach ($tarefas as $t) {
            $pessoa = $quem[self::area((string) $t->acao_tipo)] ?? null;
            if ($pessoa === null || (int) $t->business_id !== $businessId) {
                continue;
            }
            $pegou = $t->com_o_dono_em !== null;
            $com[(int) $t->id] = [
                'nome'   => $pessoa['nome'],
                'voltou' => ! $pegou && $t->created_at !== null && $t->created_at->lessThanOrEqualTo($limite),
                'pegou'  => $pegou,
            ];
        }

        return $com;
    }

    /**
     * Ajustes › Quem responde, na tela única da Jana (UC-JUNICA-84): o plano, uma linha por área com
     * quem responde hoje, e as pessoas da empresa que o dono pode escolher (sem ele mesmo, que é o
     * "Você" da tela). Só o dono recebe isto: quem chama já conferiu.
     *
     * @return array{pro: bool, areas: list<array{area: string, rotulo: string, descricao: string, user_id: int|null}>, equipe: list<array{id: int, nome: string}>}
     */
    public function paraTela(int $businessId, int $donoId): array
    {
        $areas = [];
        foreach ($this->lista($businessId) as $area => $userId) {
            $areas[] = ['area' => $area, 'rotulo' => self::ROTULOS[$area], 'descricao' => self::DESCRICOES[$area], 'user_id' => $userId];
        }

        $equipe = [];
        if ($businessId > 0) {
            $q = DB::table('users')->where('business_id', $businessId)->where('id', '!=', $donoId);
            if (Schema::hasColumn('users', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if (Schema::hasColumn('users', 'status')) {
                $q->where('status', 'active');
            }
            if (Schema::hasColumn('users', 'user_type')) {
                $q->where('user_type', 'user');
            }
            $colunas = Schema::hasColumn('users', 'surname') ? ['id', 'first_name', 'surname'] : ['id', 'first_name'];
            foreach ($q->orderBy('first_name')->limit(200)->get($colunas) as $u) {
                $nome = trim((string) $u->first_name.' '.(string) ($u->surname ?? ''));
                $equipe[] = ['id' => (int) $u->id, 'nome' => $nome !== '' ? $nome : 'Usuário '.$u->id];
            }
        }

        return ['pro' => $this->plano->ehPro($businessId), 'areas' => $areas, 'equipe' => $equipe];
    }

    /**
     * O dono escolhe quem responde pela área (`null` devolve a área ao dono). Só usuário da própria
     * empresa. Quem chama confere que é o dono.
     *
     * @throws \InvalidArgumentException área que não pode ir para outra pessoa, usuário de fora, ou empresa
     *                                    sem Jana Pro (devolver a área ao dono vale em qualquer plano)
     */
    public function definir(int $businessId, string $area, ?int $userId, int $mudadoPor): void
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('Empresa obrigatória.');
        }
        if (! isset(self::ROTULOS[$area])) {
            throw new \InvalidArgumentException('Esta área fica com o dono.');
        }
        if ($userId === null) {
            Responsavel::query()->where('business_id', $businessId)->where('area', $area)->delete();

            return;
        }
        if (! $this->plano->ehPro($businessId)) {
            throw new \InvalidArgumentException(self::SO_NO_PRO);
        }
        $daEmpresa = DB::table('users')->where('id', $userId)->where('business_id', $businessId)->exists();
        if (! $daEmpresa) {
            throw new \InvalidArgumentException('Escolha alguém da sua empresa.');
        }
        if (! self::alcanca($businessId, $area, $userId)) {
            throw new \InvalidArgumentException('Escolha alguém que veja todas as contas da empresa.');
        }

        Responsavel::query()->updateOrCreate(
            ['business_id' => $businessId, 'area' => $area],
            ['user_id' => $userId, 'mudado_por' => $mudadoPor > 0 ? $mudadoPor : null],
        );
    }
}

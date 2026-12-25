<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\Transaction;
use App\User;
use App\Utils\TransactionUtil;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Registros da pessoa: documento, leitura com aceite, treinamento, avaliação, mudança de cargo e
 * salário, listas de entrada e saída, e reembolso.
 *
 * O conteúdo (`dados`) fica cifrado, porque pode ter salário e nota de avaliação. Ler salário,
 * documento ou avaliação de outra pessoa grava quem leu em `gestao_acessos_sensiveis`.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class Pessoas
{
    public const TIPOS = ['documento', 'leitura', 'treinamento', 'avaliacao', 'cargo', 'entrada', 'saida', 'reembolso', 'adiantamento'];

    /** A própria pessoa abre só estes; o resto é de quem comanda. */
    public const PEDE_SOZINHA = ['reembolso', 'adiantamento'];

    public const MOTIVOS_SAIDA = ['pedido da pessoa', 'dispensa sem justa causa', 'dispensa por justa causa', 'acordo', 'fim do contrato', 'aposentadoria', 'outro'];

    private const LISTAS = [
        'entrada' => ['Pedir os documentos', 'Criar o acesso ao sistema', 'Entregar o equipamento', 'Apresentar a equipe e o setor', 'Combinar metas dos primeiros 90 dias'],
        'saida' => ['Desligar o acesso ao sistema', 'Recolher o equipamento', 'Passar as tarefas abertas', 'Avisar o contador', 'Conversa de saída'],
    ];

    public function __construct(private readonly Equipe $equipe, private readonly TransactionUtil $transactionUtil)
    {
    }

    // ---- leitura --------------------------------------------------------------------------------

    /** Pessoas ativas que o usuário pode ver, com cargo, setor, entrada, aniversário e tempo de casa. */
    public function lista(User $quem, ?CarbonImmutable $hoje = null): Collection
    {
        $hoje ??= CarbonImmutable::now();
        $biz = (int) $quem->business_id;
        $ids = $this->equipe->visiveis($quem);

        return DB::table('users as u')
            ->leftJoin('categories as s', fn ($j) => $j->on('s.id', '=', 'u.essentials_department_id')->where('s.business_id', $biz))
            ->leftJoin('categories as c', fn ($j) => $j->on('c.id', '=', 'u.essentials_designation_id')->where('c.business_id', $biz))
            ->leftJoin('ponto_colaborador_config as p', fn ($j) => $j->on('p.user_id', '=', 'u.id')->where('p.business_id', $biz)->whereNull('p.deleted_at'))
            ->where('u.business_id', $biz)->whereNull('u.deleted_at')->where('u.status', 'active')->where('u.user_type', 'user')
            ->when($ids !== null, fn ($q) => $q->whereIn('u.id', $ids))->orderBy('u.first_name')
            ->get(['u.id', 'u.first_name', 'u.last_name', 'u.dob', 's.name as setor', 'u.essentials_department_id as setor_id', 'c.name as cargo', 'p.admissao'])
            ->map(function ($u) use ($hoje) {
                $meses = $u->admissao ? (int) CarbonImmutable::parse($u->admissao)->diffInMonths($hoje) : null;

                return [
                    'id' => (int) $u->id, 'nome' => trim("{$u->first_name} {$u->last_name}"), 'setor' => $u->setor, 'setor_id' => $u->setor_id, 'cargo' => $u->cargo, 'admissao' => $u->admissao,
                    'tempo_de_casa' => $meses === null ? null : self::tempoDeCasa($meses),
                    // Dia e mês, sem o ano: a idade não é assunto da equipe.
                    'aniversario' => $u->dob ? substr((string) $u->dob, 5) : null,
                    'faz_anos_no_mes' => $u->dob && substr((string) $u->dob, 5, 2) === $hoje->format('m'),
                ];
            });
    }

    /** 34 meses → "2 anos e 10 meses"; 12 → "1 ano"; 0 → "menos de 1 mês". */
    private static function tempoDeCasa(int $meses): string
    {
        [$a, $m] = [intdiv($meses, 12), $meses % 12];
        $partes = array_filter([$a ? $a . ($a === 1 ? ' ano' : ' anos') : null, $m ? $m . ($m === 1 ? ' mês' : ' meses') : null]);

        return implode(' e ', $partes) ?: 'menos de 1 mês';
    }

    /** Registros de uma pessoa. Quem lê os de outra fica anotado. */
    public function registros(User $quem, int $pessoa, ?string $tipo = null): Collection
    {
        if (! $this->equipe->podeVer($quem, $pessoa)) {
            throw new DomainException('Você não vê os dados desta pessoa.');
        }
        $veSalario = $this->veSalario($quem, $pessoa);
        $r = $this->base((int) $quem->business_id)->where('user_id', $pessoa)->when($tipo, fn ($q) => $q->where('tipo', $tipo))->orderByDesc('data')->orderByDesc('id')->get()
            ->map(function ($l) use ($veSalario) {
                $dados = self::semSalario($l->dados ? (array) json_decode(Crypt::decryptString($l->dados), true) : [], $veSalario);

                return (object) (['dados' => $dados] + (array) $l);
            });
        if ((int) $quem->id !== $pessoa) {
            foreach ($r->pluck('tipo')->unique()->intersect(['documento', 'avaliacao', 'cargo', 'saida']) as $t) {
                $this->anotarLeitura($quem, $pessoa, $t);
            }
        }

        return $r;
    }

    private function veSalario(User $quem, int $pessoa): bool
    {
        return (int) $quem->id === $pessoa || $quem->can('essentials.view_all_payroll');
    }

    private static function semSalario(array $dados, bool $veSalario): array
    {
        return $veSalario ? $dados : array_diff_key($dados, ['salario' => 1, 'salario_antes' => 1]);
    }

    /** Salário mudado direto no cadastro: entra no histórico da pessoa, com quem mudou. */
    public function salarioMudou(User $quem, int $pessoa, ?float $antes, ?float $depois): void
    {
        if (round((float) $antes, 2) === round((float) $depois, 2)) {
            return;
        }
        $this->gravar((int) $quem->business_id, $pessoa, 'cargo', 'Salário mudado no cadastro', ['salario' => (float) $depois, 'salario_antes' => (float) $antes, 'motivo' => 'Mudado no cadastro da pessoa'],
            ['data' => now()->toDateString(), 'situacao' => 'feito'], (int) $quem->id);
        $this->anotarLeitura($quem, $pessoa, 'mudou_salario');
    }

    public function anotarLeitura(User $quem, ?int $deQuem, string $oQue): void
    {
        DB::table('gestao_acessos_sensiveis')->insert(['business_id' => $quem->business_id, 'quem_id' => $quem->id, 'de_quem_id' => $deQuem, 'o_que' => $oQue, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Documentos, treinamentos, leituras e tarefas de entrada/saída que vencem em `$dias` ou já venceram. */
    public function vencendo(User $quem, int $dias = 30, ?CarbonImmutable $hoje = null): Collection
    {
        $ids = $this->equipe->visiveis($quem);

        return $this->base((int) $quem->business_id)->join('users as u', 'u.id', '=', 'gestao_pessoa_registros.user_id')
            ->whereIn('tipo', ['documento', 'treinamento', 'leitura', 'entrada', 'saida'])->whereNotNull('vence_em')
            ->where(fn ($q) => $q->whereIn('tipo', ['documento', 'treinamento'])->orWhere('situacao', 'aberto'))
            ->where('vence_em', '<=', ($hoje ?? CarbonImmutable::now())->addDays($dias)->toDateString())
            // Renovado: existe outro do mesmo nome com vencimento maior.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('gestao_pessoa_registros as n')->whereColumn('n.business_id', 'gestao_pessoa_registros.business_id')
                ->whereColumn('n.user_id', 'gestao_pessoa_registros.user_id')->whereColumn('n.tipo', 'gestao_pessoa_registros.tipo')->whereColumn('n.titulo', 'gestao_pessoa_registros.titulo')
                ->whereNull('n.deleted_at')->whereColumn('n.vence_em', '>', 'gestao_pessoa_registros.vence_em')->whereNotIn('n.tipo', ['entrada', 'saida']))
            ->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('gestao_pessoa_registros.user_id', $ids)->orWhere('responsavel_id', $quem->id)))
            ->orderBy('vence_em')->limit(200)
            ->get(['gestao_pessoa_registros.id', 'gestao_pessoa_registros.user_id', 'u.first_name as pessoa', 'tipo', 'titulo', 'vence_em', 'responsavel_id']);
    }

    // ---- escrita --------------------------------------------------------------------------------

    public function registrar(User $quem, int $pessoa, string $tipo, string $titulo, array $dados = [], array $campos = []): int
    {
        $biz = (int) $quem->business_id;
        if (! in_array($tipo, self::TIPOS, true)) {
            throw new DomainException('Tipo de registro desconhecido.');
        }
        $propria = (int) $quem->id === $pessoa;
        $comanda = $quem->can('user.update') || $this->equipe->comanda($quem, $pessoa);
        if ($propria ? ! in_array($tipo, self::PEDE_SOZINHA, true) && ! $quem->can('user.update') : ! ($comanda && $this->equipe->podeVer($quem, $pessoa))) {
            throw new DomainException('Você não pode registrar isto para esta pessoa.');
        }

        return $this->gravar($biz, $pessoa, $tipo, $titulo, $dados, $campos, (int) $quem->id);
    }

    /** Cria a lista de entrada ou de saída, uma linha por tarefa, com responsável e prazo. */
    public function abrirLista(User $quem, int $pessoa, string $tipo, CarbonImmutable $data, ?string $motivo = null, ?array $tarefas = null): int
    {
        if (! isset(self::LISTAS[$tipo])) {
            throw new DomainException('Lista desconhecida.');
        }
        if ($this->base((int) $quem->business_id)->where('user_id', $pessoa)->where('tipo', $tipo)->where('data', $data->toDateString())->exists()) {
            throw new DomainException('Esta lista já foi aberta para esta pessoa.');
        }
        if ($tipo === 'saida' && ! in_array($motivo, self::MOTIVOS_SAIDA, true)) {
            throw new DomainException('Escolha o motivo da saída.');
        }
        $responsavel = $this->equipe->aprovadores((int) $quem->business_id, $pessoa)[0] ?? (int) $quem->id;

        return DB::transaction(function () use ($quem, $pessoa, $tipo, $data, $motivo, $tarefas, $responsavel) {
            $n = 0;
            foreach ($tarefas ?: self::LISTAS[$tipo] as $t) {
                $this->registrar($quem, $pessoa, $tipo, $t, $motivo ? ['motivo' => $motivo] : [], ['data' => $data->toDateString(), 'vence_em' => $data->addDays($tipo === 'saida' ? 0 : 7)->toDateString(), 'responsavel_id' => $responsavel]);
                $n++;
            }

            return $n;
        });
    }

    /** Marca como feito (tarefa), lido (leitura, só a própria pessoa) ou concluído (treinamento). */
    public function concluir(User $quem, int $id): void
    {
        $r = $this->um($quem, $id);
        $pode = $r->tipo === 'leitura' ? (int) $r->user_id === (int) $quem->id
            : (int) $r->responsavel_id === (int) $quem->id || $quem->can('user.update') || $this->equipe->comanda($quem, (int) $r->user_id);
        if (! $pode || in_array($r->tipo, ['reembolso', 'adiantamento', 'cargo'], true)) {
            throw new DomainException($r->tipo === 'leitura' ? 'Só a própria pessoa confirma a leitura.' : 'Você não pode concluir este item.');
        }
        DB::table('gestao_pessoa_registros')->where('id', $id)->where('situacao', 'aberto')
            ->update(['situacao' => $r->tipo === 'leitura' ? 'aceito' : 'feito', 'concluido_em' => now(), 'concluido_por' => $quem->id, 'updated_at' => now()]);
    }

    /**
     * Mudança de cargo ou salário a partir de uma data, com o valor de antes. Data futura espera o dia
     * (`aplicarMudancas`, no comando diário).
     */
    public function mudarCargo(User $quem, int $pessoa, CarbonImmutable $aPartirDe, ?int $cargoId, ?float $salario, string $motivo): int
    {
        if ($salario !== null && ! $quem->can('essentials.view_all_payroll')) {
            throw new DomainException('Você não tem acesso a salário.');
        }
        if ((int) $quem->id === $pessoa) {
            throw new DomainException('Outra pessoa precisa registrar a sua mudança.');
        }
        $biz = (int) $quem->business_id;
        $cargo = $cargoId ? DB::table('categories')->where('business_id', $biz)->where('category_type', 'hrm_designation')->where('id', $cargoId)->value('name') : null;
        if ($cargoId && ! $cargo) {
            throw new DomainException('Cargo não encontrado.');
        }
        $atual = DB::table('users as u')->leftJoin('categories as c', 'c.id', '=', 'u.essentials_designation_id')->where('u.business_id', $biz)->where('u.id', $pessoa)->first(['u.essentials_salary', 'c.name as cargo']);
        $id = $this->registrar($quem, $pessoa, 'cargo', $cargo ? "Cargo: {$cargo}" : 'Mudança de salário', array_filter([
            'cargo_id' => $cargoId, 'cargo' => $cargo, 'cargo_antes' => $atual->cargo ?? null, 'salario' => $salario,
            'salario_antes' => $salario !== null ? (float) ($atual->essentials_salary ?? 0) : null, 'motivo' => $motivo,
        ], fn ($v) => $v !== null), ['data' => $aPartirDe->toDateString()]);
        $this->aplicarMudancas($biz);

        return $id;
    }

    /** Leva ao cadastro as mudanças cuja data chegou, na ordem. Idempotente. */
    public function aplicarMudancas(int $biz, ?CarbonImmutable $hoje = null): int
    {
        $n = 0;
        foreach ($this->base($biz)->where('tipo', 'cargo')->where('situacao', 'aberto')->where('data', '<=', ($hoje ?? CarbonImmutable::now())->toDateString())->orderBy('data')->orderBy('id')->get() as $r) {
            $d = (array) json_decode(Crypt::decryptString($r->dados), true);
            $muda = array_filter(['essentials_designation_id' => $d['cargo_id'] ?? null, 'essentials_salary' => $d['salario'] ?? null], fn ($v) => $v !== null);
            DB::transaction(function () use ($biz, $r, $muda) {
                DB::table('users')->where('business_id', $biz)->where('id', $r->user_id)->update($muda + ['updated_at' => now()]);
                DB::table('gestao_pessoa_registros')->where('id', $r->id)->update(['situacao' => 'feito', 'concluido_em' => now()]);
            });
            $n++;
        }

        return $n;
    }

    /**
     * Aprova ou recusa reembolso e adiantamento. Cada nível aprova uma vez; acima do limite da empresa
     * o pedido sobe para o responsável do setor de cima. A última aprovação gera a conta a pagar.
     */
    public function decidir(User $quem, int $id, bool $aprova, ?string $motivo = null): string
    {
        if (! $aprova && ! trim((string) $motivo)) {
            throw new DomainException('Diga o motivo da recusa.');
        }

        return DB::transaction(function () use ($quem, $id, $aprova, $motivo) {
            $r = $this->um($quem, $id, true);
            if (! in_array($r->tipo, self::PEDE_SOZINHA, true) || $r->situacao !== 'aberto') {
                throw new DomainException('Este pedido já foi decidido.');
            }
            if ((int) $r->user_id === (int) $quem->id) {
                throw new DomainException('Outra pessoa precisa decidir o seu pedido.');
            }
            $d = (array) json_decode(Crypt::decryptString($r->dados), true);
            $niveis = $this->equipe->aprovadores((int) $quem->business_id, (int) $r->user_id);
            $precisa = (float) $d['valor'] > $this->limitePrimeiroNivel((int) $quem->business_id) ? min(2, max(1, count($niveis))) : 1;
            $feitas = $d['aprovacoes'] ?? [];
            if (! $this->ehAVezDe($quem, $niveis[count($feitas)] ?? null)) {
                throw new DomainException('Este pedido está com outra pessoa.');
            }
            $d['aprovacoes'] = [...$feitas, ['quem' => (int) $quem->id, 'quando' => now()->toDateTimeString(), 'aprovou' => $aprova, 'motivo' => $motivo]];
            $fim = ! $aprova || count($d['aprovacoes']) >= $precisa;
            $situacao = ! $aprova ? 'recusado' : ($fim ? 'aceito' : 'aberto');
            if ($situacao === 'aceito') {
                $d['conta_id'] = $this->contaAPagar($quem, $r, (float) $d['valor']);
            }
            DB::table('gestao_pessoa_registros')->where('id', $id)->update([
                'dados' => Crypt::encryptString(json_encode($d, JSON_UNESCAPED_UNICODE)), 'situacao' => $situacao,
                'responsavel_id' => $fim ? $quem->id : ($niveis[count($d['aprovacoes'])] ?? null),
                'concluido_em' => $fim ? now() : null, 'concluido_por' => $fim ? $quem->id : null, 'updated_at' => now(),
            ]);

            return $situacao;
        });
    }

    /** Sem responsável definido ou ativo, decide quem administra as pessoas. */
    private function ehAVezDe(User $quem, ?int $vez): bool
    {
        return $vez !== null ? $vez === (int) $quem->id : $quem->can('user.update');
    }

    /**
     * Reembolsos e adiantamentos que esperam esta pessoa agora. A vez é calculada na hora, e não a
     * gravada no pedido: o substituto que começou hoje vê o pedido de ontem, e o de quem saiu da
     * empresa passa para o nível de cima ou para quem administra as pessoas.
     *
     * @return Collection<int, object>
     */
    public function esperando(User $quem): Collection
    {
        $biz = (int) $quem->business_id;

        return $this->base($biz)->whereIn('tipo', self::PEDE_SOZINHA)->where('situacao', 'aberto')->where('user_id', '!=', $quem->id)->orderBy('id')->get()
            ->filter(function ($r) use ($quem, $biz) {
                $d = (array) json_decode(Crypt::decryptString($r->dados), true);

                return $this->ehAVezDe($quem, $this->equipe->aprovadores($biz, (int) $r->user_id)[count($d['aprovacoes'] ?? [])] ?? null);
            })->values();
    }

    /** Pedido de reembolso ou adiantamento feito pela própria pessoa. */
    public function pedir(User $quem, string $tipo, string $titulo, float $valor, CarbonImmutable $data, ?string $arquivo): int
    {
        if ($valor <= 0) {
            throw new DomainException('Informe o valor.');
        }
        if ($tipo === 'reembolso' && ! $arquivo) {
            throw new DomainException('Anexe a foto do comprovante.');
        }

        return $this->registrar($quem, (int) $quem->id, $tipo, $titulo, ['valor' => round($valor, 2)], [
            'data' => $data->toDateString(), 'arquivo' => $arquivo, 'responsavel_id' => $this->equipe->aprovadores((int) $quem->business_id, (int) $quem->id)[0] ?? null,
        ]);
    }

    // ---- entrada e saída do ano, dados pessoais ---------------------------------------------------

    /** Entradas e saídas do ano por setor e motivo, com a rotatividade: média de entradas e saídas ÷ equipe média. */
    public function rotatividade(int $biz, int $ano): array
    {
        $de = "{$ano}-01-01";
        $ate = "{$ano}-12-31";
        $pessoas = DB::table('ponto_colaborador_config as p')->join('users as u', 'u.id', '=', 'p.user_id')
            ->leftJoin('categories as s', fn ($j) => $j->on('s.id', '=', 'u.essentials_department_id')->where('s.business_id', $biz))
            ->where('p.business_id', $biz)->where('u.business_id', $biz)->whereNotNull('p.admissao')->get(['p.user_id', 'p.admissao', 'p.desligamento', 's.name as setor']);
        $motivos = $this->base($biz)->where('tipo', 'saida')->whereBetween('data', [$de, $ate])->get(['user_id', 'dados'])->unique('user_id')
            ->mapWithKeys(fn ($r) => [$r->user_id => json_decode(Crypt::decryptString($r->dados), true)['motivo'] ?? 'não informado']);
        $entrou = $pessoas->filter(fn ($p) => $p->admissao >= $de && $p->admissao <= $ate);
        $saiu = $pessoas->filter(fn ($p) => $p->desligamento && $p->desligamento >= $de && $p->desligamento <= $ate);
        $noDia = fn (string $dia) => $pessoas->filter(fn ($p) => $p->admissao <= $dia && (! $p->desligamento || $p->desligamento > $dia))->count();
        $media = ($noDia(($ano - 1) . '-12-31') + $noDia(min($ate, CarbonImmutable::now()->toDateString()))) / 2;

        return [
            'entradas' => $entrou->count(), 'saidas' => $saiu->count(),
            'rotatividade_pct' => $media > 0 ? round(($entrou->count() + $saiu->count()) / 2 / $media * 100, 1) : null,
            'por_setor' => $entrou->merge($saiu)->pluck('setor')->unique()->map(fn ($s) => ['setor' => $s ?: 'Sem setor', 'entradas' => $entrou->where('setor', $s)->count(), 'saidas' => $saiu->where('setor', $s)->count()])->values()->all(),
            'por_motivo' => $saiu->map(fn ($p) => $motivos[$p->user_id] ?? 'não informado')->countBy()->all(),
        ];
    }

    /** Cópia dos dados pessoais guardados sobre a pessoa (LGPD, art. 18, II). */
    public function copiaDosDados(User $quem, int $pessoa): array
    {
        if ((int) $quem->id !== $pessoa && ! $quem->can('user.update')) {
            throw new DomainException('Só a própria pessoa ou quem administra o cadastro baixa esta cópia.');
        }
        $biz = (int) $quem->business_id;
        $u = DB::table('users')->where('business_id', $biz)->where('id', $pessoa)->first([
            'first_name', 'last_name', 'email', 'contact_no', 'contact_number', 'alt_number', 'family_number', 'dob', 'gender', 'marital_status', 'blood_group',
            'permanent_address', 'current_address', 'guardian_name', 'id_proof_name', 'id_proof_number', 'essentials_salary', 'created_at']);
        if (! $u) {
            throw new DomainException('Pessoa não encontrada.');
        }
        $this->anotarLeitura($quem, $pessoa, 'copia_dos_dados');
        $veSalario = $this->veSalario($quem, $pessoa);
        if (! $veSalario) {
            unset($u->essentials_salary);
        }
        $ponto = DB::table('ponto_colaborador_config')->where('business_id', $biz)->where('user_id', $pessoa)->first(['id', 'matricula', 'cpf', 'pis', 'admissao', 'desligamento']);

        return [
            'cadastro' => (array) $u,
            'ponto' => $ponto ? ((array) $ponto + ['marcacoes' => DB::table('ponto_marcacoes')->where('business_id', $biz)->where('colaborador_config_id', $ponto->id)->orderBy('momento')->pluck('momento')->all()]) : null,
            'licencas' => DB::table('essentials_leaves')->where('business_id', $biz)->where('user_id', $pessoa)->get(['start_date', 'end_date', 'status', 'reason'])->all(),
            'registros' => $this->base($biz)->where('user_id', $pessoa)->get()->map(fn ($r) => ['tipo' => $r->tipo, 'titulo' => $r->titulo, 'data' => $r->data, 'vence_em' => $r->vence_em, 'dados' => $r->dados ? self::semSalario((array) json_decode(Crypt::decryptString($r->dados), true), $veSalario) : null])->all(),
        ];
    }

    /**
     * Apaga o que não precisa ser guardado de quem já saiu: contatos, endereço, redes, família, saúde.
     * Nome, documento, ponto, folha e registros de trabalho ficam, pela obrigação legal do empregador
     * (LGPD, art. 16, I). Prazos de guarda são do contador.
     *
     * @return list<string> campos apagados
     */
    public function apagarDadosSemObrigacao(User $quem, int $pessoa): array
    {
        if (! $quem->can('user.delete')) {
            throw new DomainException('Você não pode apagar dados de pessoas.');
        }
        $q = DB::table('users')->where('business_id', $quem->business_id)->where('id', $pessoa);
        if ((clone $q)->where('status', '!=', 'active')->doesntExist()) {
            throw new DomainException('Só de quem já saiu da empresa.');
        }
        $campos = ['contact_no', 'contact_number', 'alt_number', 'family_number', 'fb_link', 'twitter_link', 'social_media_1', 'social_media_2',
            'permanent_address', 'current_address', 'guardian_name', 'blood_group', 'marital_status', 'gender', 'avatar_url', 'bank_details'];
        $antes = (array) (clone $q)->first($campos);
        $q->update(array_fill_keys($campos, null) + ['updated_at' => now()]);
        $this->anotarLeitura($quem, $pessoa, 'apagou_dados');

        return array_keys(array_filter($antes, fn ($v) => $v !== null && $v !== ''));
    }

    // ---- miúdos ---------------------------------------------------------------------------------

    public function limitePrimeiroNivel(int $biz): float
    {
        return $this->limiteGravado($biz) ?? INF;
    }

    public function limiteGravado(int $biz): ?float
    {
        $s = json_decode((string) DB::table('business')->where('id', $biz)->value('common_settings'), true);
        $l = is_array($s) ? ($s['gestao_limite_primeiro_nivel'] ?? null) : null;

        return $l === null ? null : (float) $l;
    }

    public function mudarLimite(int $biz, ?float $limite): void
    {
        DB::transaction(function () use ($biz, $limite) {
            $e = \App\Business::whereKey($biz)->lockForUpdate()->firstOrFail();
            $e->common_settings = ['gestao_limite_primeiro_nivel' => $limite] + (array) $e->common_settings;
            $e->save();
        });
    }

    private function base(int $biz)
    {
        return DB::table('gestao_pessoa_registros')->where('gestao_pessoa_registros.business_id', $biz)->whereNull('gestao_pessoa_registros.deleted_at');
    }

    private function um(User $quem, int $id, bool $trava = false): object
    {
        return $this->base((int) $quem->business_id)->where('id', $id)->when($trava, fn ($q) => $q->lockForUpdate())->first() ?? throw new DomainException('Registro não encontrado.');
    }

    private function gravar(int $biz, int $pessoa, string $tipo, string $titulo, array $dados, array $campos, int $por): int
    {
        return DB::table('gestao_pessoa_registros')->insertGetId([
            'business_id' => $biz, 'user_id' => $pessoa, 'tipo' => $tipo, 'titulo' => mb_substr($titulo, 0, 191),
            'dados' => $dados ? Crypt::encryptString(json_encode($dados, JSON_UNESCAPED_UNICODE)) : null,
            'criado_por' => $por, 'created_at' => now(), 'updated_at' => now(),
        ] + array_intersect_key($campos, array_flip(['data', 'vence_em', 'arquivo', 'situacao', 'responsavel_id'])));
    }

    private function contaAPagar(User $quem, object $r, float $valor): int
    {
        $biz = (int) $quem->business_id;
        $nome = $r->tipo === 'reembolso' ? 'Reembolsos' : 'Adiantamentos';
        $categoria = DB::table('expense_categories')->where('business_id', $biz)->where('name', $nome)->whereNull('deleted_at')->value('id')
            ?: DB::table('expense_categories')->insertGetId(['name' => $nome, 'business_id' => $biz, 'created_at' => now(), 'updated_at' => now()]);

        return (int) Transaction::create([
            'business_id' => $biz, 'location_id' => DB::table('business_locations')->where('business_id', $biz)->whereNull('deleted_at')->orderByDesc('is_active')->orderBy('id')->value('id'),
            'type' => 'expense', 'status' => 'final', 'payment_status' => 'due',
            'ref_no' => $this->transactionUtil->generateReferenceNumber('expense', $this->transactionUtil->setAndGetReferenceCount('expense', $biz), $biz),
            'expense_category_id' => $categoria, 'expense_for' => $r->user_id, 'transaction_date' => now()->toDateTimeString(),
            'total_before_tax' => $valor, 'final_total' => $valor, 'additional_notes' => "{$nome}: {$r->titulo}", 'created_by' => $quem->id,
        ])->id;
    }
}

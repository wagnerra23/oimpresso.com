<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ParceiroExame;
use Modules\Associacoes\Entities\Voucher;

/**
 * Voucher dos parceiros da associação (US-ASSOC-048).
 *
 * O associado pede o voucher de um parceiro pelo app. A regra de liberação:
 *  - desconto (Provida e parecidos): sai liberado na hora, se a mensalidade não estiver atrasada;
 *  - parceiro que exige aprovação (gratuidade com vagas, como a Santa Cannabis): fica pendente até a
 *    associação aprovar ou recusar, com o motivo.
 *
 * Mensalidade "sem mensalidade" não bloqueia (associação que não cobra). Um pedido igual em aberto
 * (pendente, ou liberado e dentro da validade) é devolvido, sem criar outro.
 *
 * O código é aleatório e não carrega dado pessoal; o QR do voucher abre a conferência pública, que
 * mostra só as iniciais (como a carteirinha). Nada aqui fala em "plano de saúde" ou "cobertura".
 */
final class VouchersDosParceiros
{
    public const VALIDADE_DIAS = 30;

    /** Códigos de uso errados que o voucher aceita pela página pública antes de travar (US-ASSOC-049). */
    public const MAX_TENTATIVAS = 10;

    /** Sem 0/O e 1/I/L, para quem digita o código não errar. */
    private const ALFABETO = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly MensalidadesDaAssociada $mensalidades,
        private readonly AssociacoesAcesso $acesso,
    ) {}

    public function pedir(Associada $a, int $parceiroId): Voucher
    {
        $parceiro = ParceiroExame::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa e associação vêm do token.
            ->where('business_id', (int) $a->business_id)
            ->where('associacao_id', (int) $a->associacao_id)
            ->where('ativo', true)
            ->whereKey($parceiroId)
            ->first();
        if ($parceiro === null) {
            throw (new ModelNotFoundException())->setModel(ParceiroExame::class, [$parceiroId]);
        }

        if ($this->mensalidades->situacao($a)['situacao'] === 'atrasada') {
            throw new InvalidArgumentException('A sua mensalidade está atrasada. Fale com a associação para pedir o voucher.');
        }

        $aberto = Voucher::withoutGlobalScopes() // SUPERADMIN: idem, empresa do token.
            ->where('business_id', (int) $a->business_id)
            ->where('associada_id', (int) $a->id)
            ->where('parceiro_exame_id', (int) $parceiro->id)
            ->where(fn ($q) => $q->where('status', Voucher::PENDENTE)
                ->orWhere(fn ($l) => $l->where('status', Voucher::LIBERADO)->whereDate('valido_ate', '>=', now()->toDateString())))
            ->latest('id')->first();
        if ($aberto !== null) {
            return $aberto;
        }

        $libera = ! $parceiro->exige_aprovacao;

        return Voucher::withoutGlobalScopes()->create([ // SUPERADMIN: grava na empresa do token.
            'business_id' => (int) $a->business_id,
            'associacao_id' => (int) $a->associacao_id,
            'associada_id' => (int) $a->id,
            'parceiro_exame_id' => (int) $parceiro->id,
            'codigo' => $this->novoCodigo(),
            'codigo_uso' => self::novoCodigoDeUso(),
            'status' => $libera ? Voucher::LIBERADO : Voucher::PENDENTE,
            'valido_ate' => $libera ? now()->addDays(self::VALIDADE_DIAS)->toDateString() : null,
        ]);
    }

    /** @return list<array<string, mixed>> os vouchers do associado, mais novos primeiro */
    public function doAssociado(Associada $a): array
    {
        return Voucher::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa e associado vêm do token.
            ->where('business_id', (int) $a->business_id)
            ->where('associada_id', (int) $a->id)
            ->with('parceiro')->latest('id')->limit(50)->get()
            ->map(fn (Voucher $v) => $this->paraOAssociado($v))->values()->all();
    }

    /** O voucher do associado, para imprimir. Null se não for dele (mesmo 404 de "não existe"). */
    public function doAssociadoPorId(Associada $a, int $id): ?Voucher
    {
        return Voucher::withoutGlobalScopes() // SUPERADMIN: idem.
            ->where('business_id', (int) $a->business_id)
            ->where('associada_id', (int) $a->id)
            ->with('parceiro')->find($id);
    }

    /** @return array<string, mixed> */
    public function paraOAssociado(Voucher $v): array
    {
        $p = $v->parceiro;

        return [
            'id' => (int) $v->id,
            'parceiro' => (string) $p?->parceiro,
            'servico' => (string) $p?->exame,
            'tipo' => (string) ($p?->tipo ?? 'exame'),
            'situacao' => $this->situacao($v),
            'valido_ate' => $v->valido_ate?->format('Y-m-d'),
            'motivo_recusa' => $v->status === Voucher::RECUSADO ? $v->motivo_recusa : null,
            // Só o associado vê; ele informa ao parceiro no atendimento (US-ASSOC-049).
            'codigo_uso' => $this->situacao($v) === Voucher::LIBERADO ? $v->codigo_uso : null,
            'usado_em' => $v->usado_em?->format('Y-m-d'),
            'pedido_em' => $v->created_at?->format('Y-m-d'),
        ];
    }

    /**
     * O parceiro, sem login, marca o voucher como usado na página do QR (US-ASSOC-049). A proteção é o
     * código de uso de 6 números que só o associado tem (app e voucher impresso): quem só viu o QR não
     * marca. Código errado conta tentativa; com {@see self::MAX_TENTATIVAS} erradas o voucher não aceita
     * mais pela página. A troca de status é um UPDATE condicional, então dois cliques não usam duas vezes.
     *
     * @throws InvalidArgumentException com a frase que a página mostra ao parceiro
     */
    public function marcarUsado(string $codigo, string $confirmacao): void
    {
        $v = $this->porCodigo($codigo);
        if ($v === null || $this->conferir($codigo) === null) {
            throw new InvalidArgumentException('Este voucher não confere.');
        }
        if ($v->status === Voucher::USADO) {
            throw new InvalidArgumentException('Este voucher já foi usado em '.$v->usado_em?->format('d/m/Y').'.');
        }
        if ($this->situacao($v) !== Voucher::LIBERADO) {
            throw new InvalidArgumentException('Este voucher não está válido para uso.');
        }
        if ($v->tentativas_uso >= self::MAX_TENTATIVAS) {
            throw new InvalidArgumentException('Muitas tentativas com o código errado. Peça ao associado para falar com a associação.');
        }
        $confirmacao = preg_replace('/\D/', '', $confirmacao) ?? '';
        if ($v->codigo_uso === null || ! hash_equals((string) $v->codigo_uso, $confirmacao)) {
            Voucher::withoutGlobalScopes()->whereKey($v->id)->increment('tentativas_uso'); // SUPERADMIN: a linha já foi achada pelo código único.
            throw new InvalidArgumentException('Código de uso não confere. Peça ao associado o código de 6 números do voucher.');
        }
        $mudou = Voucher::withoutGlobalScopes() // SUPERADMIN: idem; o WHERE no status impede o uso duplo.
            ->whereKey($v->id)->where('business_id', (int) $v->business_id)
            ->where('status', Voucher::LIBERADO)->whereNull('usado_em')
            ->update(['status' => Voucher::USADO, 'usado_em' => now(), 'updated_at' => now()]);
        if ($mudou !== 1) {
            throw new InvalidArgumentException('Este voucher já foi usado.');
        }
    }

    /**
     * Pedidos pendentes das associações que o usuário alcança. Na empresa da plataforma o nome do
     * associado não aparece (ADR 0469): só o número da carteirinha.
     *
     * @param list<int> $associacoes
     * @return list<array<string, mixed>>
     */
    public function pendentes(int $businessId, array $associacoes): array
    {
        $semNome = $this->acesso->ehEmpresaDaPlataforma($businessId);
        $lista = Voucher::query()->where('business_id', $businessId)
            ->whereIn('associacao_id', $associacoes ?: [0])
            ->where('status', Voucher::PENDENTE)
            ->with('parceiro')->oldest('id')->limit(200)->get();
        $associadas = Associada::query()->where('business_id', $businessId)
            ->whereIn('id', $lista->pluck('associada_id'))->with('contato:id,name')->get()->keyBy('id');

        return $lista->map(function (Voucher $v) use ($associadas, $semNome) {
            $a = $associadas->get($v->associada_id);

            return [
                'id' => (int) $v->id,
                'associado' => $a === null ? '—' : ($semNome ? CarteirinhaConferivel::numero($a) : (string) $a->contato?->getAttribute('name')),
                'parceiro' => (string) $v->parceiro?->parceiro,
                'servico' => (string) $v->parceiro?->exame,
                'pedido_em' => $v->created_at?->format('Y-m-d'),
            ];
        })->values()->all();
    }

    /**
     * Quantos vouchers cada parceiro liberou (para a associação mostrar ao parceiro e na prestação de contas).
     *
     * @param list<int> $parceiros
     * @return array<int, int>
     */
    public function liberadosPorParceiro(int $businessId, array $parceiros): array
    {
        return Voucher::query()->where('business_id', $businessId)
            ->whereIn('parceiro_exame_id', $parceiros ?: [0])
            ->whereIn('status', [Voucher::LIBERADO, Voucher::USADO]) // usado também foi liberado (US-ASSOC-049)
            ->groupBy('parceiro_exame_id')
            ->pluck(DB::raw('COUNT(*) as n'), 'parceiro_exame_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Quantos vouchers de cada parceiro o parceiro já marcou como usados (US-ASSOC-049): atendimentos, não pedidos.
     *
     * @param list<int> $parceiros
     * @return array<int, int>
     */
    public function usadosPorParceiro(int $businessId, array $parceiros): array
    {
        return Voucher::query()->where('business_id', $businessId)
            ->whereIn('parceiro_exame_id', $parceiros ?: [0])
            ->where('status', Voucher::USADO)
            ->groupBy('parceiro_exame_id')
            ->pluck(DB::raw('COUNT(*) as n'), 'parceiro_exame_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    public function aprovar(Voucher $v, int $userId): void
    {
        $this->exigirPendente($v);
        $v->forceFill([
            'status' => Voucher::LIBERADO,
            'valido_ate' => now()->addDays(self::VALIDADE_DIAS)->toDateString(),
            'decidido_por' => $userId,
            'decidido_em' => now(),
        ])->save();
    }

    public function recusar(Voucher $v, string $motivo, int $userId): void
    {
        $this->exigirPendente($v);
        $v->forceFill([
            'status' => Voucher::RECUSADO,
            'motivo_recusa' => trim($motivo),
            'decidido_por' => $userId,
            'decidido_em' => now(),
        ])->save();
    }

    /**
     * Conferência pública pelo QR. Null para código inexistente, associado desligado ou empresa sem o
     * pacote: quem chama mostra o mesmo "não confere". Só iniciais e o número da carteirinha.
     *
     * @return array<string, mixed>|null
     */
    public function conferir(string $codigo): ?array
    {
        $v = $this->porCodigo($codigo);
        if ($v === null || ! $this->acesso->pacoteAtivo((int) $v->business_id)) {
            return null;
        }
        $a = Associada::withoutGlobalScopes() // SUPERADMIN: filtra pela empresa da própria linha do voucher.
            ->where('business_id', (int) $v->business_id)->whereKey($v->associada_id)->where('situacao', 'ativa')->first();
        if ($a === null) {
            return null;
        }
        $associacao = (string) Associacao::withoutGlobalScopes() // SUPERADMIN: idem.
            ->where('business_id', (int) $v->business_id)->whereKey($v->associacao_id)->value('nome');
        $nome = (string) DB::table('contacts')->where('business_id', (int) $v->business_id)->where('id', $a->contact_id)->value('name');

        return [
            'situacao' => $this->situacao($v),
            'associacao' => $associacao,
            'parceiro' => (string) $v->parceiro?->parceiro,
            'servico' => (string) $v->parceiro?->exame,
            'preco_desconto' => $v->parceiro?->preco_desconto !== null ? (float) $v->parceiro->preco_desconto : null,
            'valido_ate' => $v->valido_ate?->format('d/m/Y'),
            'iniciais' => CarteirinhaConferivel::iniciais($nome),
            'numero' => CarteirinhaConferivel::numero($a),
            'codigo' => self::formatar($v->codigo),
            'usado_em' => $v->usado_em?->format('d/m/Y'),
            'tentativas_esgotadas' => $v->tentativas_uso >= self::MAX_TENTATIVAS,
        ];
    }

    private function porCodigo(string $codigo): ?Voucher
    {
        $codigo = strtoupper(str_replace(['-', ' '], '', $codigo));
        if (! preg_match('/^['.self::ALFABETO.']{10}$/', $codigo)) {
            return null;
        }

        return Voucher::withoutGlobalScopes() // SUPERADMIN: rota pública; o código é único e a empresa vem da linha.
            ->where('codigo', $codigo)->with('parceiro')->first();
    }

    /** liberado | vencido | pendente | recusado | usado */
    public function situacao(Voucher $v): string
    {
        if ($v->status === Voucher::LIBERADO && $v->vencido()) {
            return 'vencido';
        }

        return $v->status;
    }

    public static function formatar(string $codigo): string
    {
        return substr($codigo, 0, 5).'-'.substr($codigo, 5);
    }

    /** Endereço que o QR do voucher abre: o mesmo site do link do portal. */
    public static function url(Voucher $v): string
    {
        $base = rtrim((string) config('associacoes.portal.url_base', ''), '/');

        return ($base !== '' ? $base : rtrim((string) config('app.url'), '/')).'/associacoes/voucher/'.self::formatar($v->codigo);
    }

    private function exigirPendente(Voucher $v): void
    {
        if ($v->status !== Voucher::PENDENTE) {
            throw new InvalidArgumentException('Este pedido já foi decidido.');
        }
    }

    public static function novoCodigoDeUso(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function novoCodigo(): string
    {
        do {
            $c = '';
            for ($i = 0; $i < 10; $i++) {
                $c .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
            }
        } while (Voucher::withoutGlobalScopes()->where('codigo', $c)->exists()); // SUPERADMIN: o código é único na tabela inteira.

        return $c;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Pessoas\PessoaEscopo;
use App\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Segmentos e campanhas (G15) e a lista do dia de quem chamar (IA-M02), chave `campanhas_da_loja`, UC-VLOJ-520 a 526.
 *
 * A campanha é um segmento e um texto. O sistema monta a lista e a mensagem de cada cliente; QUEM MANDA É A PESSOA, uma a uma,
 * e marca "Já chamei". Nada sai daqui. Conta simples sobre as vendas, sem IA paga.
 *
 * Quem recusou WhatsApp nunca entra. Quem ainda não respondeu se aceita só entra quando a pessoa pede, e a tela diz quantas são.
 * Tier 0: empresa recebida; quem só vê os próprios clientes só recebe os próprios.
 */
final class CampanhasDaLoja
{
    public const REGRA = 'campanhas_da_loja';

    public const LIMITE = 200;

    private const NO_DIA = 20;

    /** Quem foi chamada não volta à lista do dia por este tempo. */
    private const DESCANSO = 30;

    private const SUMIU = 60;

    /** @return list<array{id: int, nome: string, texto: string, filtro: array<string, mixed>, chamadas: int}> */
    public function todas(int $biz): array
    {
        $chamadas = DB::table('loja_chamadas')->where('business_id', $biz)->whereNotNull('campanha_id')->groupBy('campanha_id')->selectRaw('campanha_id, COUNT(DISTINCT contact_id) as n')->pluck('n', 'campanha_id');

        return DB::table('loja_campanhas')->where('business_id', $biz)->orderByDesc('id')->limit(100)->get()
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->nome, 'texto' => (string) $c->texto, 'filtro' => (array) json_decode((string) $c->filtro, true), 'chamadas' => (int) ($chamadas[$c->id] ?? 0)])->all();
    }

    /** @param array<string, mixed> $filtro */
    public function salvar(int $biz, string $nome, array $filtro, string $texto, int $userId): int
    {
        return (int) DB::table('loja_campanhas')->insertGetId(['business_id' => $biz, 'nome' => $nome, 'filtro' => json_encode($filtro), 'texto' => $texto, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function excluir(int $biz, int $id): void
    {
        abort_if(DB::table('loja_campanhas')->where('business_id', $biz)->where('id', $id)->delete() === 0, 404);
    }

    /**
     * Quantas entram no segmento e quantas ficam de fora, com o porquê.
     *
     * @param  array<string, mixed>  $filtro
     * @return array{entram: int, sem_resposta: int, recusaram: int, sem_celular: int}
     */
    public function contar(int $biz, User $user, array $filtro): array
    {
        $todas = $this->segmento($biz, $user, $filtro);
        $com = fn (Builder $q) => $q->whereRaw("COALESCE(contacts.mobile, '') <> ''");
        $semResposta = $com(clone $todas)->whereNull('contacts.whatsapp_consent')->count();

        return ['entram' => $com($this->quePode(clone $todas, $filtro))->count(), 'sem_resposta' => empty($filtro['sem_resposta']) ? $semResposta : 0,
            'recusaram' => (clone $todas)->where('contacts.whatsapp_consent', 0)->count(), 'sem_celular' => (clone $todas)->whereRaw("COALESCE(contacts.mobile, '') = ''")->count()];
    }

    /**
     * A lista da campanha, com a mensagem de cada uma. Quem falta chamar vem primeiro.
     *
     * @return array{campanha: array{id: int, nome: string}, clientes: list<array<string, mixed>>, cortou: bool}
     */
    public function lista(int $biz, User $user, int $id): array
    {
        $c = DB::table('loja_campanhas')->where('business_id', $biz)->where('id', $id)->first();
        abort_if($c === null, 404);
        $filtro = (array) json_decode((string) $c->filtro, true);
        $chamadas = DB::table('loja_chamadas')->where('business_id', $biz)->where('campanha_id', $id)->groupBy('contact_id')->selectRaw('contact_id, MAX(created_at) as quando');
        $linhas = $this->quePode($this->segmento($biz, $user, $filtro), $filtro)->whereRaw("COALESCE(contacts.mobile, '') <> ''")->leftJoinSub($chamadas, 'j', 'j.contact_id', '=', 'contacts.id')
            ->orderByRaw('j.quando IS NOT NULL')->orderByDesc('u.ultima')->orderBy('contacts.id')->limit(self::LIMITE + 1)->get(['contacts.id', 'contacts.name', 'contacts.mobile', 'u.ultima', 'j.quando']);

        return ['campanha' => ['id' => $id, 'nome' => (string) $c->nome], 'cortou' => $linhas->count() > self::LIMITE, 'clientes' => $linhas->take(self::LIMITE)->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name,
            'celular' => (string) $l->mobile, 'ultima' => $l->ultima, 'chamada_em' => $l->quando, 'texto' => self::escrever((string) $c->texto, (string) $l->name)])->values()->all()];
    }

    /**
     * Até 20 clientes para chamar hoje, uma razão cada: aniversário, peça nova do tamanho dela, crédito parado e quem sumiu.
     *
     * @return array{clientes: list<array{id: int, nome: string, celular: string, motivo: string, porque: string, texto: string}>, sem_resposta: int}
     */
    public function doDia(int $biz, User $user, bool $semResposta): array
    {
        $descansa = DB::table('loja_chamadas')->where('business_id', $biz)->where('created_at', '>=', now()->subDays(self::DESCANSO))->select('contact_id');
        $filtro = ['sem_resposta' => $semResposta];
        $base = fn () => $this->segmento($biz, $user, [])->whereRaw("COALESCE(contacts.mobile, '') <> ''")->whereNotIn('contacts.id', $descansa);
        $achadas = [];
        $por = function (string $motivo, iterable $linhas, callable $porque, callable $texto) use (&$achadas): void {
            foreach ($linhas as $l) {
                if (count($achadas) >= self::NO_DIA) {
                    return;
                }
                $achadas[(int) $l->id] ??= ['id' => (int) $l->id, 'nome' => (string) $l->name, 'celular' => (string) $l->mobile, 'motivo' => $motivo, 'porque' => $porque($l), 'texto' => self::escrever($texto($l), (string) $l->name)];
            }
        };
        $campos = ['contacts.id', 'contacts.name', 'contacts.mobile', 'contacts.balance', 'u.ultima'];
        $hoje = today();
        $motivos = [
            'aniversario' => fn (Builder $q) => $q->where(fn ($w) => $w->where('contacts.aniversario_mmdd', $hoje->format('m-d'))->orWhere(fn ($x) => $x->whereNull('contacts.aniversario_mmdd')
                ->whereRaw('MONTH(COALESCE(contacts.nascimento, contacts.dob)) = ? AND DAY(COALESCE(contacts.nascimento, contacts.dob)) = ?', [$hoje->month, $hoje->day])))->orderBy('contacts.id'),
            'credito' => fn (Builder $q) => $q->where('contacts.balance', '>', 0)->orderByDesc('contacts.balance')->orderBy('contacts.id'),
            'sumiu' => fn (Builder $q) => $q->where('u.ultima', '<=', $hoje->copy()->subDays(self::SUMIU)->toDateString())->where('u.vezes', '>=', 2)->orderByDesc('u.total')->orderBy('contacts.id'),
        ];
        $por('aniversario', $motivos['aniversario']($this->quePode($base(), $filtro))->limit(self::NO_DIA)->get($campos), fn () => 'Faz aniversário hoje.', fn () => 'Oi, {nome}! Hoje é seu dia: parabéns! Passe na loja quando puder, vamos adorar ver você.');
        $novidade = $this->pecaNovaDoTamanho($biz, $user);
        $por('novidade', $novidade === [] ? [] : $this->quePode($base(), $filtro)->whereIn('contacts.id', array_keys($novidade))->orderByDesc('u.ultima')->orderBy('contacts.id')->limit(self::NO_DIA)->get($campos),
            fn ($l) => "Chegou {$novidade[$l->id]['peca']} no tamanho dela ({$novidade[$l->id]['tamanho']}).", fn ($l) => "Oi, {nome}! Chegou {$novidade[$l->id]['peca']} e tem no {$novidade[$l->id]['tamanho']}. Quer que eu separe para você provar?");
        $por('credito', $motivos['credito']($this->quePode($base(), $filtro))->limit(self::NO_DIA)->get($campos), fn ($l) => 'Tem R$ '.number_format((float) $l->balance, 2, ',', '.').' de crédito parado.',
            fn ($l) => 'Oi, {nome}! Você tem R$ '.number_format((float) $l->balance, 2, ',', '.').' de crédito aqui na loja. Quer ver as novidades?');
        $por('sumiu', $motivos['sumiu']($this->quePode($base(), $filtro))->limit(self::NO_DIA)->get($campos), fn ($l) => 'Comprava sempre e não vem há '.(int) Carbon::parse($l->ultima)->diffInDays($hoje).' dias.',
            fn () => 'Oi, {nome}! Faz um tempo que você não aparece. Separei umas peças que são a sua cara, quer que eu mande fotos?');
        $sem = 0;
        if (! $semResposta) {
            $ids = array_merge(...array_map(fn ($m) => $m($base()->whereNull('contacts.whatsapp_consent'))->limit(500)->pluck('contacts.id')->all(), array_values($motivos)));
            $ids = [...$ids, ...($novidade === [] ? [] : $base()->whereNull('contacts.whatsapp_consent')->whereIn('contacts.id', array_keys($novidade))->pluck('contacts.id')->all())];
            $sem = count(array_unique($ids));
        }

        return ['clientes' => array_values($achadas), 'sem_resposta' => $sem];
    }

    /** Marca que a pessoa chamou. Repetir no mesmo dia, pela mesma campanha, não duplica. */
    public function chamei(int $biz, User $user, int $cliente, ?int $campanha, ?string $motivo): void
    {
        abort_if($this->visiveis($biz, $user)->where('contacts.id', $cliente)->doesntExist(), 404);
        abort_if($campanha !== null && DB::table('loja_campanhas')->where('business_id', $biz)->where('id', $campanha)->doesntExist(), 404);
        $ja = DB::table('loja_chamadas')->where('business_id', $biz)->where('contact_id', $cliente)->where('campanha_id', $campanha)->where('created_at', '>=', today())->exists();
        if (! $ja) {
            DB::table('loja_chamadas')->insert(['business_id' => $biz, 'contact_id' => $cliente, 'campanha_id' => $campanha, 'motivo' => $motivo, 'user_id' => $user->id, 'created_at' => now()]);
        }
    }

    /** `{nome}` vira o primeiro nome. */
    private static function escrever(string $texto, string $nome): string
    {
        $primeiro = mb_convert_case(trim(explode(' ', trim($nome))[0]), MB_CASE_TITLE);

        return str_replace('{nome}', $primeiro, $texto);
    }

    /** @param array<string, mixed> $filtro */
    private function quePode(Builder $q, array $filtro): Builder
    {
        return empty($filtro['sem_resposta']) ? $q->where('contacts.whatsapp_consent', 1) : $q->where(fn ($w) => $w->whereNull('contacts.whatsapp_consent')->orWhere('contacts.whatsapp_consent', 1));
    }

    private function visiveis(int $biz, User $user): Builder
    {
        $q = DB::table('contacts')->where('contacts.business_id', $biz)->whereNull('contacts.deleted_at')->whereIn('contacts.type', ['customer', 'both'])->where('contacts.is_default', 0)
            ->where(fn ($w) => $w->whereNull('contacts.contact_status')->orWhere('contacts.contact_status', '<>', 'inactive'));
        PessoaEscopo::viewOwn($q, 'customer', $user);

        return $q;
    }

    /**
     * As clientes do segmento, com a última compra (`u.ultima`), quantas vezes e quanto compraram em 12 meses. Filtro vazio = todas.
     *
     * @param  array<string, mixed>  $f
     */
    private function segmento(int $biz, User $user, array $f): Builder
    {
        $vendas = fn () => DB::table('transactions as t')->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')->when($f['loja'] ?? null, fn ($q, $l) => $q->where('t.location_id', $l));
        $ano = now()->subYear();
        $ultima = $vendas()->groupBy('t.contact_id')->selectRaw('t.contact_id, DATE(MAX(t.transaction_date)) as ultima, SUM(t.transaction_date >= ?) as vezes, SUM(IF(t.transaction_date >= ?, t.final_total, 0)) as total', [$ano, $ano]);
        $q = $this->visiveis($biz, $user)->leftJoinSub($ultima, 'u', 'u.contact_id', '=', 'contacts.id');
        $dias = (int) ($f['comprou_dias'] ?? 0);
        if (! empty($f['loja'])) {
            $q->whereNotNull('u.ultima');
        }
        if ($dias > 0) {
            $q->where('u.ultima', '>=', today()->subDays($dias)->toDateString());
        }
        if (! empty($f['sem_comprar_dias'])) {
            $q->where('u.ultima', '<=', today()->subDays((int) $f['sem_comprar_dias'])->toDateString());
        }
        if (! empty($f['gastou'])) {
            // Menos o que devolveu; no período escolhido, ou em 12 meses.
            $de = $dias > 0 ? today()->subDays($dias) : $ano;
            $gasto = DB::table('transactions as t')->where('t.business_id', $biz)->where('t.transaction_date', '>=', $de)->when($f['loja'] ?? null, fn ($w, $l) => $w->where('t.location_id', $l))
                ->where(fn ($w) => $w->where(fn ($x) => $x->where('t.type', 'sell')->where('t.status', 'final'))->orWhere(fn ($x) => $x->where('t.type', 'sell_return')->where('t.status', '<>', 'cancelled')))
                ->groupBy('t.contact_id')->havingRaw("SUM(IF(t.type = 'sell', t.final_total, -t.final_total)) >= ?", [(float) $f['gastou'] - 0.005])->select('t.contact_id');
            $q->whereIn('contacts.id', $gasto);
        }
        $ficou = fn () => $vendas()->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->join('products as p', 'p.id', '=', 'l.product_id')->whereRaw('l.quantity > l.quantity_returned')
            ->when($dias > 0, fn ($w) => $w->where('t.transaction_date', '>=', today()->subDays($dias)))->select('t.contact_id');
        if (! empty($f['categoria'])) {
            $q->whereIn('contacts.id', $ficou()->where(fn ($w) => $w->where('p.category_id', $f['categoria'])->orWhere('p.sub_category_id', $f['categoria'])));
        }
        if (! empty($f['colecao'])) {
            $q->whereIn('contacts.id', $ficou()->where('p.colecao', $f['colecao']));
        }
        if (! empty($f['tamanho'])) {
            $tamanho = mb_strtoupper(trim((string) $f['tamanho']));
            $nomes = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->where('v.name', 'like', '%'.addcslashes($tamanho, '%_\\').'%')->distinct()->pluck('v.name')
                ->filter(fn ($n) => mb_strtoupper(TamanhoECor::separar((string) $n)[0]) === $tamanho)->values()->all();
            $q->where(fn ($w) => $w->whereRaw('UPPER(TRIM(contacts.tamanho_blusa)) = ?', [$tamanho])->orWhereRaw('UPPER(TRIM(contacts.tamanho_calca)) = ?', [$tamanho])->orWhereRaw('UPPER(TRIM(contacts.tamanho_calcado)) = ?', [$tamanho])
                ->orWhereIn('contacts.id', $ficou()->join('variations as v', 'v.id', '=', 'l.variation_id')->whereIn('v.name', $nomes)));
        }

        return $q;
    }

    /**
     * Peça cadastrada há até 7 dias, com saldo nas lojas da pessoa, no tamanho que a cliente levou e não devolveu na mesma categoria.
     *
     * @return array<int, array{peca: string, tamanho: string}>
     */
    private function pecaNovaDoTamanho(int $biz, User $user): array
    {
        $lojas = $user->permitted_locations($biz);
        $novas = [];
        foreach (DB::table('products as p')->join('variations as v', 'v.product_id', '=', 'p.id')->join('variation_location_details as d', 'd.variation_id', '=', 'v.id')->where('p.business_id', $biz)->whereNull('p.deleted_at')->whereNull('v.deleted_at')
            ->where('p.is_inactive', 0)->where('p.not_for_selling', 0)->whereNotNull('p.category_id')->where('p.created_at', '>=', now()->subDays(7))->where('d.qty_available', '>', 0)
            ->when($lojas !== 'all', fn ($q) => $q->whereIn('d.location_id', (array) $lojas))->orderByDesc('p.id')->orderBy('v.id')->limit(500)->get(['p.name', 'p.category_id', 'v.name as grade']) as $n) {
            $tamanho = mb_strtoupper(TamanhoECor::separar((string) $n->grade)[0]);
            if ($tamanho !== '') {
                $novas["{$n->category_id}|{$tamanho}"] ??= ['peca' => (string) $n->name, 'tamanho' => $tamanho];
            }
        }
        if ($novas === []) {
            return [];
        }
        $saida = [];
        foreach (DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('products as p', 'p.id', '=', 'l.product_id')->join('variations as v', 'v.id', '=', 'l.variation_id')->where('t.business_id', $biz)
            ->where('t.type', 'sell')->where('t.status', 'final')->where('t.transaction_date', '>=', now()->subYear())->whereRaw('l.quantity > l.quantity_returned')->whereIn('p.category_id', array_unique(array_map(fn ($k) => (int) explode('|', $k)[0], array_keys($novas))))
            ->orderByDesc('t.transaction_date')->limit(5000)->get(['t.contact_id', 'p.category_id', 'v.name']) as $l) {
            $n = $novas[$l->category_id.'|'.mb_strtoupper(TamanhoECor::separar((string) $l->name)[0])] ?? null;
            if ($n !== null) {
                $saida[(int) $l->contact_id] ??= $n;
            }
        }

        return $saida;
    }
}

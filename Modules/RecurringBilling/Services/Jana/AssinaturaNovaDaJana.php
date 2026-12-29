<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\Contracts\Jana\MensalidadeParaCriar;
use App\Services\Jana\RascunhosAoLado;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Financeiro\Contracts\MesesCobradosNoLegado;
use Modules\RecurringBilling\Http\Middleware\RecurringBillingLiberado;
use Modules\RecurringBilling\Services\NotaDaAssinatura;

/**
 * A mensalidade que a Jana preencheu pela conversa, aberta no drawer "Nova assinatura" da Cobrança recorrente para a
 * pessoa conferir e salvar (UC-JUNICA-83). Molde do `CompraNovaDaJana`: a tela é a de sempre e o Salvar é o mesmo
 * `POST /recurring-billing`, que valida tudo de novo.
 *
 * O rascunho fica em `jana_rascunhos` (tipo {@see self::TIPO}, `registro_id` 0: a assinatura ainda não existe), com
 * UM campo `assinatura`, nos nomes que o `StoreAssinaturaRequest` recebe (o drawer preenche sem traduzir). Não há
 * "dia de vencimento" na tela: "todo dia 10" vira a próxima data dia 10 em `data_proxima_cobranca`. A nota segue o
 * contrato do {@see NotaDaAssinatura} (`{tipo, servico, descricao}`; sem nota dita = herda do plano). Mês que já tem
 * conta a receber do Delphi para o cliente é pulado, com aviso ({@see MesesCobradosNoLegado}, regra [W] 2026-12-18).
 *
 * Valor: é o que a pessoa falou, só com ponto ou vírgula decimal e até 2 casas. Separador de milhar volta como
 * pergunta (regra mestre de valor: nada de número ambíguo). A pessoa confere no drawer antes de salvar.
 *
 * Tier 0 (ADR 0093): o cliente é achado e relido só na empresa e só se não foi excluído; o rascunho só abre para a
 * pessoa e a empresa que pediram. Permissão = a de criar assinatura (`recurringbilling.subscriptions.manage`, a da
 * `SubscriptionPolicy::create`) + o pacote da empresa.
 */
final class AssinaturaNovaDaJana implements FichaAoLado, MensalidadeParaCriar
{
    public const TIPO = 'assinatura_nova';

    private const CICLOS = ['mensal', 'trimestral', 'semestral', 'anual'];

    private const FORMAS = ['boleto', 'pix', 'cartao'];

    private const NOTAS = ['nfse' => 'NFS-e', 'nfe' => 'NF-e', 'none' => 'Sem nota'];

    public function tipo(): string
    {
        return self::TIPO;
    }

    /** O id de quem pede; o contrato recebe Authorizable, que não traz o identificador. */
    private static function idDe(Authorizable $usuario): int
    {
        return $usuario instanceof Authenticatable ? (int) $usuario->getAuthIdentifier() : 0;
    }

    public function disponivelPara(Authorizable $usuario, int $businessId): bool
    {
        return $businessId > 0
            && (int) ($usuario->business_id ?? 0) === $businessId
            && $usuario->can('recurringbilling.subscriptions.manage')
            && RecurringBillingLiberado::pacoteAtivo($businessId);
    }

    public function guardar(Authorizable $usuario, int $businessId, array $pedido): array
    {
        if (! $this->disponivelPara($usuario, $businessId)) {
            return ['ok' => false, 'pergunta' => 'Você não tem permissão para criar mensalidade nesta empresa.'];
        }
        $nome = trim((string) $pedido['cliente']);
        if ($nome === '') {
            return ['ok' => false, 'pergunta' => 'De qual cliente é a mensalidade?'];
        }
        $achados = $this->exato($this->clientesComONome($businessId, $nome), $nome);
        if (count($achados) !== 1) {
            return ['ok' => false, 'pergunta' => $achados === []
                ? "Não achei o cliente \"{$nome}\" no cadastro. Escreva o nome como está cadastrado."
                : 'Achei '.count($achados)." clientes com \"{$nome}\": ".implode(', ', array_slice($achados, 0, 6)).'. Qual deles?'];
        }
        $valor = self::valor($pedido['valor'] ?? null);
        if ($valor === null) {
            return ['ok' => false, 'pergunta' => 'Qual o valor da mensalidade? Escreva só o número, por exemplo 150,00.'];
        }
        $dia = (int) ($pedido['dia'] ?? 0);
        if ($dia < 1 || $dia > 31) {
            return ['ok' => false, 'pergunta' => 'Em que dia do mês vence a mensalidade?'];
        }
        $ciclo = strtolower(trim((string) ($pedido['ciclo'] ?? ''))) ?: 'mensal';
        $forma = strtolower(trim((string) ($pedido['forma_pagamento'] ?? ''))) ?: 'boleto';
        if (! in_array($ciclo, self::CICLOS, true) || ! in_array($forma, self::FORMAS, true)) {
            return ['ok' => false, 'pergunta' => 'O ciclo é mensal, trimestral, semestral ou anual, e a forma é boleto, pix ou cartão. Qual?'];
        }
        $nota = is_array($pedido['nota'] ?? null) ? $pedido['nota'] : null;
        $v = Validator::make(['nota' => $nota], NotaDaAssinatura::regras(), NotaDaAssinatura::mensagens());
        if ($v->fails()) {
            return ['ok' => false, 'pergunta' => (string) $v->errors()->first()];
        }
        $nota = NotaDaAssinatura::normalizar($nota);
        $descricao = trim((string) ($pedido['descricao'] ?? ''));
        $contactId = (int) array_key_first($achados);
        [$data, $pulados] = $this->semMesJaCobrado($businessId, $contactId, $dia, self::proximoDia($dia, CarbonImmutable::today()));

        $id = app(RascunhosAoLado::class)->guardar($businessId, self::idDe($usuario), self::TIPO, 0, [[
            'campo' => 'assinatura',
            'contact_id' => $contactId,
            'plan_id' => null,
            'valor' => $valor,
            'ciclo' => $ciclo,
            'data_proxima_cobranca' => $data->toDateString(),
            'gateway' => 'inter',
            'forma_pagamento' => $forma,
            'descricao' => $descricao === '' ? null : mb_substr($descricao, 0, 255),
            'nota' => $nota,
        ]], 'Pedido na conversa');

        return ['ok' => true, 'tipo' => self::TIPO, 'id' => $id, 'resumo' => [
            'Cliente: '.(string) reset($achados),
            'Valor: '.Ficha::reais($valor).' ('.$ciclo.')',
            'Próxima cobrança: '.$data->format('d/m/Y'),
            'Nota: '.self::rotuloDaNota($nota),
        ], ...($pulados === [] ? [] : ['aviso' => 'O cliente já tem cobrança do sistema antigo em '.implode(', ', $pulados)
            .'. Para não cobrar duas vezes o mesmo mês, a primeira cobrança ficou em '.$data->format('d/m/Y').'.'])];
    }

    /**
     * O rascunho aberto desta pessoa, nos nomes do `StoreAssinaturaRequest` + `contact_name`, ou `null` se o id não é
     * o rascunho aberto dela nesta empresa. Cliente que saiu do cadastro volta sem cliente (a pessoa escolhe de novo).
     *
     * @phpstan-impure
     *
     * @return array{id: int, contact_id: int|null, contact_name: string|null, plan_id: null, valor: float, ciclo: string, data_proxima_cobranca: string, gateway: string, forma_pagamento: string, descricao: string|null, nota: array{tipo: string, servico: string|null, descricao: string|null}|null}|null
     */
    public function paraTela(int $businessId, int $userId, int $rascunhoId): ?array
    {
        if ($businessId <= 0 || $userId <= 0 || $rascunhoId <= 0) {
            return null;
        }
        $r = app(RascunhosAoLado::class)->abertoPorId($businessId, $userId, $rascunhoId, self::TIPO, 0);
        $a = $r === null ? null : collect($r['campos'])->firstWhere('campo', 'assinatura');
        if (! is_array($a)) {
            return null;
        }
        $cliente = $this->cliente($businessId, (int) ($a['contact_id'] ?? 0));
        $hoje = CarbonImmutable::today()->toDateString();
        $data = (string) ($a['data_proxima_cobranca'] ?? '');

        return [
            'id' => $r['id'],
            'contact_id' => $cliente['id'] ?? null,
            'contact_name' => $cliente['nome'] ?? null,
            'plan_id' => null,
            'valor' => round((float) ($a['valor'] ?? 0), 2),
            'ciclo' => (string) ($a['ciclo'] ?? 'mensal'),
            // Rascunho de ontem com a data de ontem: a tela recusaria; vai a de hoje e a pessoa confere.
            'data_proxima_cobranca' => $data !== '' && $data >= $hoje ? $data : $hoje,
            'gateway' => (string) ($a['gateway'] ?? 'inter'),
            'forma_pagamento' => (string) ($a['forma_pagamento'] ?? 'boleto'),
            'descricao' => isset($a['descricao']) ? (string) $a['descricao'] : null,
            'nota' => NotaDaAssinatura::normalizar(is_array($a['nota'] ?? null) ? $a['nota'] : null),
        ];
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        if (! $this->disponivelPara($usuario, $businessId)) {
            return null;
        }
        $r = $this->paraTela($businessId, self::idDe($usuario), $id);
        if ($r === null) {
            return null;
        }

        return new Ficha(
            caminho: 'Finanças › Cobrança recorrente',
            titulo: 'Mensalidade nova',
            campos: Ficha::campos([
                ['cliente', 'Cliente', (string) ($r['contact_name'] ?? '')],
                ['valor', 'Valor', Ficha::reais($r['valor']).' · '.$r['ciclo']],
                ['proxima', 'Próxima cobrança', CarbonImmutable::parse($r['data_proxima_cobranca'])->format('d/m/Y')],
                ['nota', 'Nota fiscal', self::rotuloDaNota($r['nota'])],
                ['situacao', 'Situação', 'Preenchida pela Jana, falta salvar'],
            ]),
            href: "/recurring-billing?rascunho={$id}",
            rotuloDoLink: 'Abrir a mensalidade',
        );
    }

    /**
     * Regra [W] 2026-12-18: a Jana nunca propõe cobrar duas vezes o mesmo mês. Se o mês da data proposta já tem conta
     * a receber do Delphi para o cliente, a data vai para o mesmo dia do mês seguinte, até achar um mês livre.
     *
     * @return array{0: CarbonImmutable, 1: list<string>} a data e os meses pulados (`MM/AAAA`)
     */
    private function semMesJaCobrado(int $businessId, int $contactId, int $dia, CarbonImmutable $data): array
    {
        if (! app()->bound(MesesCobradosNoLegado::class)) {
            return [$data, []];
        }
        $cobrados = array_flip(app(MesesCobradosNoLegado::class)->meses($businessId, $contactId, $data->format('Y-m')));
        $pulados = [];
        while (isset($cobrados[$data->format('Y-m')]) && count($pulados) < 24) {
            $pulados[] = $data->format('m/Y');
            $proximo = $data->startOfMonth()->addMonthNoOverflow();
            $data = $proximo->setDay(min($dia, $proximo->daysInMonth));
        }

        return [$data, $pulados];
    }

    /** O próximo dia `$dia` a partir de hoje (hoje conta); mês sem o dia (31 em junho) usa o último dia do mês. */
    public static function proximoDia(int $dia, CarbonImmutable $hoje): CarbonImmutable
    {
        $neste = $hoje->startOfMonth()->setDay(min($dia, $hoje->daysInMonth));
        if ($neste->greaterThanOrEqualTo($hoje->startOfDay())) {
            return $neste;
        }
        $proximo = $hoje->startOfMonth()->addMonthNoOverflow();

        return $proximo->setDay(min($dia, $proximo->daysInMonth));
    }

    /** Número falado: inteiro ou com UMA vírgula/ponto decimal e até 2 casas; > 0. Milhar ou texto = null. */
    public static function valor(mixed $falado): ?float
    {
        if (is_int($falado) || is_float($falado)) {
            $v = round((float) $falado, 2);
        } elseif (is_string($falado) && preg_match('/^\s*(\d+)(?:[.,](\d{1,2}))?\s*$/', $falado, $m)) {
            $v = round((float) ($m[1].'.'.($m[2] ?? '0')), 2);
        } else {
            return null;
        }

        return $v > 0 ? $v : null;
    }

    /** @param  array{tipo: string, servico: string|null, descricao: string|null}|null  $nota */
    private static function rotuloDaNota(?array $nota): string
    {
        if ($nota === null) {
            return 'A do plano';
        }

        return self::NOTAS[$nota['tipo']].($nota['tipo'] === 'nfse' && $nota['servico'] ? ' · serviço '.$nota['servico'] : '');
    }

    /** @return array<int, string> cliente da empresa, não excluído, como a busca de cliente da tela */
    private function clientesComONome(int $businessId, string $nome): array
    {
        $like = '%'.addcslashes($nome, '%_\\').'%';

        return DB::table('contacts')->where('business_id', $businessId)->whereIn('type', ['customer', 'both'])
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('supplier_business_name', 'like', $like))
            ->orderBy('id')->limit(7)->get(['id', 'name', 'supplier_business_name'])
            ->mapWithKeys(fn ($c) => [(int) $c->id => trim((string) ($c->name ?: $c->supplier_business_name))])
            ->all();
    }

    /**
     * Entre vários parecidos, o de nome igual ao falado (sem caixa nem espaços nas pontas) decide sozinho.
     *
     * @param  array<int, string>  $achados
     * @return array<int, string>
     */
    private function exato(array $achados, string $falado): array
    {
        $iguais = array_filter($achados, fn (string $n) => mb_strtolower(trim($n)) === mb_strtolower(trim($falado)));

        return count($iguais) === 1 ? $iguais : $achados;
    }

    /** @return array{id: int, nome: string}|null */
    private function cliente(int $businessId, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $id)
            ->whereNull('deleted_at')->first(['id', 'name', 'supplier_business_name']);

        return $c === null ? null : ['id' => (int) $c->id, 'nome' => trim((string) ($c->name ?: $c->supplier_business_name))];
    }
}

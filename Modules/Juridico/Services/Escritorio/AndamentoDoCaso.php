<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use App\Services\Funcoes\FuncoesDaEmpresa;
use DomainException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\CalculadoraDePrazo;
use Modules\Juridico\Services\RegistroDeAcesso;

/** Andamentos em ordem, etapa do caso, próximo passo, compromissos e a mensagem pronta para o cliente. */
final class AndamentoDoCaso
{
    public function __construct(private readonly RegistroDeAcesso $registro, private readonly FuncoesDaEmpresa $funcoes, private readonly EquipeDoEscritorio $equipe, private readonly CalculadoraDePrazo $calc, private readonly PrazosDoEscritorio $prazos) {}

    /** Devolve null quando o mesmo andamento já está no caso. */
    public function lancar(Caso $c, Carbon $quando, string $texto, string $origem = 'manual', ?string $paraCliente = null, ?int $processoId = null, ?int $autorId = null, ?string $chave = null): ?int
    {
        $texto = trim($texto);
        if (mb_strlen($texto) < 3 || $quando->isAfter(now()->addDay())) {
            throw new DomainException('Escreva o andamento e uma data até hoje.');
        }
        $k = hash('sha256', $chave ?? $c->id.'|'.$quando->toDateTimeString().'|'.ProcessosDoCaso::chave($texto));
        $novo = DB::table('jr_andamentos')->insertOrIgnore(['business_id' => (int) $c->business_id, 'caso_id' => $c->id, 'processo_id' => $processoId, 'quando' => $quando, 'texto' => $texto, 'para_cliente' => $paraCliente !== null && trim($paraCliente) !== '' ? trim($paraCliente) : null,
            'origem' => $origem, 'chave' => $k, 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);

        return $novo === 1 ? (int) DB::table('jr_andamentos')->where('business_id', (int) $c->business_id)->where('chave', $k)->value('id') : null;
    }

    /** Explica o andamento ao cliente e devolve a mensagem para o advogado enviar. */
    public function explicar(Caso $c, int $id, string $simples, Authenticatable $quem): string
    {
        if (mb_strlen(trim($simples)) < 5 || DB::table('jr_andamentos')->where('caso_id', $c->id)->where('id', $id)->update(['para_cliente' => trim($simples), 'updated_at' => now()]) !== 1) {
            throw new DomainException('Escreva em poucas palavras o que aconteceu.');
        }
        $this->registro->doCaso($c, $quem, 'andamento_explicado', ['andamento_id' => $id]);
        $nome = (string) DB::table('contacts')->where('business_id', (int) $c->business_id)->where('id', $c->contact_id)->value('name');

        return 'Olá, '.\Illuminate\Support\Str::before($nome, ' ').'! Novidade do seu caso: '.trim($simples);
    }

    /** @return int quantos próximos passos nasceram com a mudança */
    public function mover(Caso $c, string $etapa, ?Authenticatable $quem): int
    {
        $etapas = (array) config('juridico.etapas');
        if (! isset($etapas[$etapa])) {
            throw new DomainException('Escolha uma etapa.');
        }
        if ($c->situacao === 'encerrado') {
            throw new DomainException('Este caso está encerrado.');
        }
        if ($c->etapa === $etapa) {
            return 0;
        }

        return DB::transaction(function () use ($c, $etapa, $quem) {
            $de = $c->etapa;
            $c->forceFill(['etapa' => $etapa, 'etapa_em' => now(), 'situacao' => $c->situacao === 'novo' ? 'em_andamento' : $c->situacao])->save();
            $this->registro->doCaso($c, $quem, 'etapa_mudou', ['de' => $de, 'para' => $etapa]);
            $n = 0;
            if ($this->funcoes->ligada((int) $c->business_id, 'juridico', 'proximo_passo')) {
                $resp = $this->equipe->hoje((int) $c->business_id, $this->equipe->responsavel($c), null, (int) $c->contact_id);
                $feriados = $this->prazos->feriados((int) $c->business_id, null);
                foreach (DB::table('jr_passos')->where('business_id', (int) $c->business_id)->where('etapa', $etapa)->whereIn('area', ['', (string) $c->area])->orderBy('id')->get() as $p) {
                    $dia = $this->calc->vencimento(now()->toImmutable(), max(1, (int) $p->dias), 'expediente', $feriados);
                    $n += DB::table('jr_compromissos')->insertOrIgnore(['business_id' => (int) $c->business_id, 'caso_id' => $c->id, 'tipo' => 'tarefa', 'titulo' => $p->titulo, 'inicio' => $dia->setTime(9, 0), 'responsavel_id' => $resp, 'chave' => 'passo:'.$c->id.':'.$p->id,
                        'created_by' => $quem !== null ? (int) $quem->getAuthIdentifier() : null, 'created_at' => now(), 'updated_at' => now()]);
                }
            }

            return $n;
        });
    }

    /** @param  array{tipo: string, titulo: string, inicio: Carbon, local?: ?string, link?: ?string, levar?: ?string, responsavel_id?: ?int}  $d */
    public function compromisso(int $businessId, ?Caso $c, array $d, ?int $autorId): int
    {
        if (! array_key_exists($d['tipo'], (array) config('juridico.compromissos')) || trim($d['titulo']) === '') {
            throw new DomainException('Escolha o tipo e escreva o título.');
        }
        if (! empty($d['link']) && preg_match('#^https://[^\s]+$#', $d['link']) !== 1) {
            throw new DomainException('O link precisa começar com https://.');
        }
        $resp = $d['responsavel_id'] ?? ($c !== null ? $this->equipe->responsavel($c) : $autorId);
        $resp !== null && $this->equipe->daCasa($businessId, $resp);
        $resp !== null && $c !== null && $this->equipe->recusarBarrado($c, $resp);
        $quem = $this->equipe->hoje($businessId, $resp, $d['inicio'], $c !== null ? (int) $c->contact_id : null);
        if ($quem !== null && in_array($d['tipo'], ['audiencia', 'pericia'], true)
            && DB::table('jr_compromissos')->where('business_id', $businessId)->where('responsavel_id', $quem)->whereNull('cancelado_em')->whereIn('tipo', ['audiencia', 'pericia'])->whereBetween('inicio', [$d['inicio']->copy()->subMinutes(59), $d['inicio']->copy()->addMinutes(59)])->exists()) {
            throw new DomainException('Quem cuida já tem audiência ou perícia neste horário.');
        }

        return (int) DB::table('jr_compromissos')->insertGetId(['business_id' => $businessId, 'caso_id' => $c?->id, 'tipo' => $d['tipo'], 'titulo' => mb_substr(trim($d['titulo']), 0, 191), 'inicio' => $d['inicio'], 'local' => $d['local'] ?? null, 'link' => $d['link'] ?? null, 'levar' => $d['levar'] ?? null,
            'responsavel_id' => $quem, 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Lembrete da audiência ou da perícia, para o advogado enviar. Sem assunto nem número do processo. */
    public function lembrete(int $businessId, int $id): string
    {
        $x = DB::table('jr_compromissos as k')->join('jr_casos as c', 'c.id', '=', 'k.caso_id')->join('contacts as p', 'p.id', '=', 'c.contact_id')->where('k.business_id', $businessId)->where('k.id', $id)->first(['k.*', 'p.name']) ?? throw new DomainException('Este compromisso não é de um cliente.');
        $q = Carbon::parse($x->inicio);

        return 'Olá, '.\Illuminate\Support\Str::before((string) $x->name, ' ').'! Lembrete: '.mb_strtolower((string) config('juridico.compromissos.'.$x->tipo)).' em '.$q->format('d/m/Y').' às '.$q->format('H:i').'.'
            .($x->local ? "\nLocal: ".$x->local : '').($x->link ? "\nLink: ".$x->link : '').($x->levar ? "\nLeve: ".$x->levar : '');
    }

    /**
     * Movimentos do processo na base pública do CNJ (DataJud). Precisa da chave pública em `services.datajud.chave`.
     *
     * @return int andamentos novos
     */
    public function buscarNoTribunal(Caso $c, object $processo): int
    {
        $chave = (string) config('services.datajud.chave');
        if ($chave === '') {
            throw new DomainException('A consulta ao tribunal ainda não foi configurada.');
        }
        // Endereços do Anexo II do tutorial do CNJ: api_publica_tjsc, api_publica_trt12, api_publica_tre-sc. O STF não está na base.
        $alias = strtolower((string) $processo->tribunal);
        if ($alias === '' || $alias === 'stf') {
            throw new DomainException('Não reconheço o tribunal deste número.');
        }
        $r = Http::withHeaders(['Authorization' => 'APIKey '.$chave])->timeout(20)->acceptJson()->post(rtrim((string) config('juridico.datajud.url'), '/')."/api_publica_{$alias}/_search", ['query' => ['match' => ['numeroProcesso' => $processo->numero]]]);
        if (! $r->successful()) {
            throw new DomainException('O tribunal não respondeu agora. Tente mais tarde.');
        }
        $n = 0;
        foreach ((array) $r->json('hits.hits', []) as $h) {
            if ((string) data_get($h, '_source.numeroProcesso') !== $processo->numero) {
                continue;
            }
            foreach ((array) data_get($h, '_source.movimentos', []) as $m) {
                $nome = trim((string) ($m['nome'] ?? ''));
                $data = (string) ($m['dataHora'] ?? '');
                if ($nome !== '' && $data !== '') {
                    $comp = implode(', ', array_filter(array_map(fn ($x) => $x['nome'] ?? null, (array) ($m['complementosTabelados'] ?? []))));
                    $n += $this->lancar($c, Carbon::parse($data)->setTimezone((string) config('app.timezone')), $nome.($comp !== '' ? ' ('.$comp.')' : ''), 'tribunal', null, (int) $processo->id, null, 'cnj:'.$processo->numero.':'.($m['codigo'] ?? $nome).':'.$data) !== null ? 1 : 0;
                }
            }
        }
        DB::table('jr_processos')->where('id', $processo->id)->update(['consultado_em' => now(), 'updated_at' => now()]);

        return $n;
    }
}

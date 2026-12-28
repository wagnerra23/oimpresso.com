<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use App\Services\Funcoes\FuncoesDaEmpresa;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\CalculadoraDePrazo;
use Throwable;

/**
 * Publicações do Diário de Justiça Eletrônico Nacional, pela OAB dos advogados do escritório. Cada uma
 * vira uma linha a tratar e só sai da lista quando alguém decide. Publicação é o primeiro dia útil depois
 * da disponibilização, e o prazo começa no dia útil seguinte (CPC, art. 224, §§ 2º e 3º).
 */
final class PublicacoesDoDiario
{
    private const POR_PAGINA = 50;

    public function __construct(private readonly CalculadoraDePrazo $calc, private readonly PrazosDoEscritorio $prazos, private readonly AndamentoDoCaso $andamentos, private readonly FuncoesDaEmpresa $funcoes) {}

    public function publicadaEm(CarbonImmutable $disponibilizada, array $feriados = []): CarbonImmutable
    {
        do {
            $disponibilizada = $disponibilizada->addDay();
        } while (! $this->calc->util($disponibilizada, $feriados));

        return $disponibilizada;
    }

    /**
     * Busca desde o último dia que deu certo. Falha de um dia não avança a marca: a próxima busca refaz.
     *
     * @return array{novas: int, falhas: list<string>}
     */
    public function buscar(int $businessId): array
    {
        $this->funcoes->exigir($businessId, 'juridico', 'diario');
        $r = ['novas' => 0, 'falhas' => []];
        // SUPERADMIN: roda também no comando diário, sem sessão; a empresa é explícita.
        foreach (Advogado::withoutGlobalScopes()->where('business_id', $businessId)->where('situacao', 'ativo')->get() as $a) {
            $de = $a->getAttribute('diario_ate') !== null ? Carbon::parse($a->getAttribute('diario_ate')) : today()->subDays(7);
            try {
                $itens = [];
                // De 50 em 50: acima disso o Diário pode devolver a lista vazia com o total preenchido, sem dar erro.
                for ($p = 1; ; $p++) {
                    if ($p > 200) {
                        throw new DomainException('publicações demais para uma busca só');
                    }
                    $x = Http::timeout(30)->retry(2, 500, throw: false)->acceptJson()->get((string) config('juridico.diario.url'), ['numeroOab' => preg_replace('/\D/', '', (string) $a->oab_numero), 'ufOab' => $a->oab_uf,
                        'dataDisponibilizacaoInicio' => $de->toDateString(), 'dataDisponibilizacaoFim' => today()->toDateString(), 'itensPorPagina' => self::POR_PAGINA, 'pagina' => $p]);
                    if (! $x->successful() || ! is_array($x->json('items'))) {
                        throw new DomainException('o Diário não respondeu');
                    }
                    $itens = array_merge($itens, $x->json('items'));
                    if (count($x->json('items')) < self::POR_PAGINA) {
                        break;
                    }
                }
                // Veio menos do que o próprio Diário diz que tem: não avança a marca, a próxima busca refaz.
                if (count($itens) < (int) $x->json('count', 0)) {
                    throw new DomainException('a lista veio incompleta');
                }
                $r['novas'] += $this->receber($businessId, $itens, $a->oab_uf.' '.$a->oab_numero);
                DB::table('jr_advogados')->where('id', $a->id)->update(['diario_ate' => today()->toDateString()]);
            } catch (Throwable $e) {
                Log::warning('juridico.diario.falha', ['business_id' => $businessId, 'advogado_id' => $a->id, 'erro' => $e::class]);
                $r['falhas'][] = 'OAB '.$a->oab_uf.' '.$a->oab_numero.', desde '.$de->format('d/m/Y');
            }
        }

        return $r;
    }

    /** @param  list<array<string, mixed>>  $itens  @return int quantas eram novas */
    public function receber(int $businessId, array $itens, ?string $oab = null): int
    {
        $n = 0;
        foreach ($itens as $i) {
            $id = (string) ($i['id'] ?? $i['hash'] ?? '');
            $dia = (string) ($i['data_disponibilizacao'] ?? $i['dataDisponibilizacao'] ?? $i['datadisponibilizacao'] ?? '');
            $num = (string) preg_replace('/\D/', '', (string) ($i['numero_processo'] ?? $i['numeroProcesso'] ?? $i['numeroprocessocommascara'] ?? ''));
            if ($id === '' || $dia === '') {
                // Sem identificação não dá para saber se repete: guarda mesmo assim, para ninguém perder prazo.
                $id = 'sem-id:'.hash('sha256', json_encode($i) ?: serialize($i));
                $dia = $dia !== '' ? $dia : today()->toDateString();
            }
            $disp = CarbonImmutable::parse(preg_match('#^(\d{2})/(\d{2})/(\d{4})#', $dia, $m) === 1 ? "{$m[3]}-{$m[2]}-{$m[1]}" : $dia)->startOfDay();
            $trib = (string) ($i['siglaTribunal'] ?? $i['sigla_tribunal'] ?? (strlen($num) === 20 ? NumeroCnj::tribunal($num) : ''));
            $texto = trim(html_entity_decode(strip_tags((string) preg_replace('#<(br|/p|/div)[^>]*>#i', "\n", (string) ($i['texto'] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $proc = strlen($num) === 20 ? DB::table('jr_processos')->where('business_id', $businessId)->where('numero', $num)->first(['id', 'caso_id']) : null;
            $n += DB::transaction(function () use ($businessId, $id, $num, $trib, $i, $disp, $texto, $oab, $proc) {
                $novo = DB::table('jr_publicacoes')->insertOrIgnore(['business_id' => $businessId, 'origem_chave' => mb_substr($id, 0, 100), 'numero' => strlen($num) === 20 ? $num : null, 'tribunal' => mb_substr($trib, 0, 12) ?: null, 'orgao' => mb_substr((string) ($i['nomeOrgao'] ?? $i['nome_orgao'] ?? ''), 0, 191) ?: null,
                    'disponibilizada_em' => $disp->toDateString(), 'publicada_em' => $this->publicadaEm($disp, $this->prazos->feriados($businessId, $trib))->toDateString(), 'texto' => $texto !== '' ? $texto : '(sem texto: abra no site do Diário)', 'oab' => $oab, 'caso_id' => $proc?->caso_id, 'created_at' => now(), 'updated_at' => now()]);
                if ($novo === 1 && $proc !== null) {
                    // SUPERADMIN: roda no comando; caso da mesma empresa da publicação.
                    $c = Caso::withoutGlobalScopes()->where('business_id', $businessId)->find((int) $proc->caso_id);
                    $c !== null && $this->andamentos->lancar($c, Carbon::parse($disp), 'Publicação no Diário: '.mb_strimwidth($texto, 0, 400, '…'), 'diario', null, (int) $proc->id, null, 'djen:'.$id);
                }

                return $novo;
            });
        }

        return $n;
    }

    /** @return list<string> processos que apareceram no Diário e ainda não são casos do escritório */
    public function processosSemCaso(int $businessId): array
    {
        return DB::table('jr_publicacoes as p')->where('p.business_id', $businessId)->whereNotNull('p.numero')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('jr_processos as x')->whereColumn('x.business_id', 'p.business_id')->whereColumn('x.numero', 'p.numero'))->distinct()->orderBy('p.numero')->limit(500)->pluck('p.numero')->all();
    }

    /** Processo cadastrado depois: as publicações dele passam a ser do caso. */
    public function ligar(int $businessId, string $numero, int $casoId): int
    {
        return DB::table('jr_publicacoes')->where('business_id', $businessId)->where('numero', $numero)->whereNull('caso_id')->update(['caso_id' => $casoId, 'updated_at' => now()]);
    }

    /** @param  array{acao: string, tipo?: string, dias?: int, descricao?: string, motivo?: string}  $d */
    public function tratar(int $businessId, int $id, Authenticatable $quem, array $d): string
    {
        return DB::transaction(function () use ($businessId, $id, $quem, $d) {
            $p = DB::table('jr_publicacoes')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Publicação não encontrada.');
            if ($p->situacao !== 'tratar') {
                throw new DomainException('Esta publicação já foi tratada.');
            }
            $prazo = null;
            if ($d['acao'] === 'prazo') {
                $c = $p->caso_id !== null ? Caso::query()->where('business_id', $businessId)->find($p->caso_id) : null;
                if ($c === null) {
                    throw new DomainException('Cadastre o processo '.NumeroCnj::formatar($p->numero).' em um caso antes de criar o prazo.');
                }
                $prazo = $this->prazos->criar($c, ['tipo' => $d['tipo'] ?? 'processual', 'descricao' => trim((string) ($d['descricao'] ?? '')) ?: 'Prazo da publicação de '.Carbon::parse($p->publicada_em)->format('d/m/Y'), 'inicio' => (string) $p->publicada_em, 'dias' => (int) ($d['dias'] ?? 0) ?: throw new DomainException('Informe quantos dias.'), 'tribunal' => $p->tribunal], $quem);
            } elseif (! in_array($d['acao'], ['ciencia', 'descartar'], true)) {
                throw new DomainException('Escolha o que fazer.');
            } elseif ($d['acao'] === 'descartar' && mb_strlen(trim((string) ($d['motivo'] ?? ''))) < 5) {
                throw new DomainException('Escreva por que não é do escritório.');
            }
            DB::table('jr_publicacoes')->where('id', $id)->update(['situacao' => $d['acao'] === 'descartar' ? 'descartada' : 'tratada', 'como' => $prazo !== null ? 'prazo criado' : ($d['acao'] === 'ciencia' ? 'só ciência' : mb_substr(trim((string) $d['motivo']), 0, 255)), 'prazo_id' => $prazo?->id,
                'tratada_por' => (int) $quem->getAuthIdentifier(), 'tratada_em' => now(), 'updated_at' => now()]);

            return $prazo !== null ? 'Prazo criado: vence em '.$prazo->vence_em->format('d/m/Y').'.' : ($d['acao'] === 'ciencia' ? 'Marcada como lida.' : 'Descartada, com o motivo.');
        });
    }

    /**
     * Várias de uma vez. Cada publicação é tratada sozinha: a que não dá continua na lista, com o motivo.
     *
     * @param  list<int>  $ids  @param  array<string, mixed>  $d
     * @return array{feitas: int, ficaram: array<string, int>}
     */
    public function tratarEmLote(int $businessId, array $ids, Authenticatable $quem, array $d): array
    {
        $r = ['feitas' => 0, 'ficaram' => []];
        foreach ($ids as $id) {
            try {
                $this->tratar($businessId, (int) $id, $quem, $d);
                $r['feitas']++;
            } catch (DomainException $e) {
                $m = str_starts_with($e->getMessage(), 'Cadastre o processo') ? 'sem caso cadastrado' : $e->getMessage();
                $r['ficaram'][$m] = ($r['ficaram'][$m] ?? 0) + 1;
            }
        }

        return $r;
    }
}

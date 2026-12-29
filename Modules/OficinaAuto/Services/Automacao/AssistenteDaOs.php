<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Automacao;

use App\Support\Privacy\PiiRedactor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Transcription;
use Modules\OficinaAuto\Ai\Agents\LeitorDaOficinaAgent;
use Modules\OficinaAuto\Ai\Agents\RedatorDaOficinaAgent;
use Modules\OficinaAuto\Entities\OaInspectionItem;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\Recursos\FrotaDaOficina;
use Modules\OficinaAuto\Services\Recursos\OrcamentoDaOs;

/**
 * Função `ia`: a IA lê e sugere; quem grava e quem envia é a pessoa. Nada aqui muda a OS.
 *  - Sai do sistema sem nome, placa, telefone nem documento.
 *  - Serviço sugerido só passa se for da casa; preço nunca vem da IA.
 *  - Número que não estava nos dados volta em `conferir`, para a tela avisar.
 */
final class AssistenteDaOs
{
    public function __construct(private readonly ChamadaDeIa $ia, private readonly OrcamentoDaOs $orcamento, private readonly PiiRedactor $sigilo) {}

    public function ditar(int $businessId, UploadedFile $audio): string
    {
        $texto = trim((string) $this->ia->pedir($businessId, 'oficina.ditar', fn () => Transcription::of($audio)->language('pt')->timeout(45)->generate()));

        return $texto !== '' ? $texto : throw new RegraDaOficina('Não deu para entender o áudio. Grave de novo, mais perto do microfone.');
    }

    /** @return array{texto:string,conferir:list<string>} */
    public function escrever(ServiceOrder $os, string $tarefa, ?string $texto): array
    {
        $dados = match ($tarefa) {
            'texto_cliente' => trim((string) $texto) !== '' ? (string) $texto : $this->achados($os),
            'resumo' => $this->historico($os),
            default => $this->situacao($os)."\nPergunta do cliente: ".$texto,
        };

        return $this->redigir((int) $os->business_id, $tarefa, $this->semDadosPessoais($os, $dados));
    }

    /** @return array{servicos:list<array{id:int,nome:string,total:float,motivo:string}>,faltando:list<string>} */
    public function servicos(ServiceOrder $os): array
    {
        $r = $this->ler($os, 'servicos', $this->achados($os)."\n\n".$this->servicosDaCasa((int) $os->business_id));

        return ['servicos' => $this->soDaCasa($os, $r['servicos'] ?? []), 'faltando' => array_slice(array_values(array_filter((array) ($r['faltando'] ?? []), 'is_string')), 0, 10)];
    }

    /** @return list<array{causa:string,conferir:string}> */
    public function causas(ServiceOrder $os): array
    {
        $r = $this->ler($os, 'causas', $this->achados($os));

        return array_slice(array_values(array_filter((array) ($r['causas'] ?? []), fn ($c) => is_string($c['causa'] ?? null) && is_string($c['conferir'] ?? null))), 0, 5);
    }

    /** @return list<array{categoria:string,descricao:string,severity:string}> prontos para a vistoria, que a pessoa confirma */
    public function vistoria(ServiceOrder $os, string $fala): array
    {
        $itens = [];
        foreach ((array) ($this->ler($os, 'vistoria', $fala)['itens'] ?? []) as $i) {
            if (in_array($i['categoria'] ?? null, OaInspectionItem::CATEGORIAS, true) && in_array($i['situacao'] ?? null, OaInspectionItem::SEVERITIES_VALIDAS, true) && trim((string) ($i['descricao'] ?? '')) !== '') {
                $itens[] = ['categoria' => $i['categoria'], 'descricao' => mb_substr(trim($i['descricao']), 0, 255), 'severity' => $i['situacao']];
            }
        }

        return array_slice($itens, 0, 30);
    }

    /** @return array{descricao:string,severity:string,servicos:list<array{id:int,nome:string,total:float,motivo:string}>} */
    public function foto(ServiceOrder $os, UploadedFile $foto): array
    {
        $r = $this->ler($os, 'foto', $this->achados($os)."\n\n".$this->servicosDaCasa((int) $os->business_id), [Image::fromBase64(base64_encode((string) $foto->get()), (string) $foto->getMimeType())]);
        if (! ($r['da_para_ver'] ?? false) || ! in_array($r['situacao'] ?? null, OaInspectionItem::SEVERITIES_VALIDAS, true)) {
            throw new RegraDaOficina('Não deu para reconhecer a peça. Tire outra foto, de perto e com luz.');
        }

        return ['descricao' => trim((string) $r['descricao']), 'severity' => $r['situacao'], 'servicos' => $this->soDaCasa($os, $r['servicos'] ?? [])];
    }

    /** A IA só entende a pergunta; quem acha as OS é a consulta de sempre. @return array{situacao:string,dias:?int,termo:?string,ordens:list<array{os:int,placa:?string,servico:?string,desde:?string}>} */
    public function perguntar(int $businessId, string $pergunta): array
    {
        $r = $this->ia->pedir($businessId, 'oficina.pergunta', fn () => (new LeitorDaOficinaAgent('pergunta', $businessId))->prompt("DADOS\n".$this->sigilo->redact($pergunta)."\nFIM DOS DADOS"));
        if (! ($r['entendi'] ?? false) || ! in_array($r['situacao'] ?? null, LeitorDaOficinaAgent::SITUACOES, true)) {
            throw new RegraDaOficina('Só sei responder sobre as ordens de serviço. Exemplo: quais carros estão prontos há mais de 3 dias?');
        }
        $dias = is_int($r['dias'] ?? null) && $r['dias'] > 0 ? min($r['dias'], 3650) : null;
        $termo = is_string($r['termo'] ?? null) && trim($r['termo']) !== '' ? trim($r['termo']) : null;

        return ['situacao' => $r['situacao'], 'dias' => $dias, 'termo' => $termo, 'ordens' => $this->ordens($businessId, $r['situacao'], $dias, $termo)];
    }

    /** @return array{texto:string,conferir:list<string>,carros:list<array<string,mixed>>} */
    public function relatorioDaFrota(int $businessId, int $contactId, string $mes): array
    {
        $frota = app(FrotaDaOficina::class);
        if ($frota->contrato($businessId, $contactId) === null) {
            throw new RegraDaOficina('Este cliente não tem contrato de frota ativo.');
        }
        $carros = $frota->custoPorCarro($businessId, $contactId, $mes.'-01', now()->createFromFormat('Y-m-d', $mes.'-01')->endOfMonth()->toDateString());
        if ($carros === []) {
            throw new RegraDaOficina('Nenhuma OS concluída desta frota no mês.');
        }
        $linhas = array_map(fn (array $c, int $i) => 'Carro '.($i + 1).": {$c['os']} OS, gasto ".number_format($c['gasto'], 2, ',', '.').($c['por_km'] === null ? '' : ', por km '.number_format($c['por_km'], 2, ',', '.')), $carros, array_keys($carros));
        $r = $this->redigir($businessId, 'frota', 'Total do mês: '.number_format(array_sum(array_column($carros, 'gasto')), 2, ',', '.').' em '.count($carros)." carros.\n".implode("\n", $linhas));
        // Os carros vão sem placa e voltam com ela; do último para o primeiro, para "Carro 1" não pegar "Carro 12".
        foreach (array_reverse($carros, true) as $i => $c) {
            $r['texto'] = str_ireplace('Carro '.($i + 1), (string) $c['placa'], $r['texto']);
        }

        return $r + ['carros' => $carros];
    }

    /** @return array{texto:string,conferir:list<string>} */
    private function redigir(int $businessId, string $tarefa, string $dados): array
    {
        $texto = trim((string) $this->ia->pedir($businessId, 'oficina.'.$tarefa, fn () => (new RedatorDaOficinaAgent($tarefa, $businessId))->prompt("DADOS\n{$dados}\nFIM DOS DADOS")));
        if ($texto === '') {
            throw new RegraDaOficina('A IA não devolveu um texto. Tente de novo.');
        }
        preg_match_all('/\d[\d.,]*/', $texto, $no);
        $so = fn (string $n): string => rtrim($n, '.,');

        return ['texto' => $texto, 'conferir' => array_values(array_unique(array_filter(array_map($so, $no[0]), fn (string $n) => ! str_contains($dados, $n))))];
    }

    /** @param list<Image> $anexos */
    private function ler(ServiceOrder $os, string $tarefa, string $dados, array $anexos = []): mixed
    {
        $dados = $this->semDadosPessoais($os, $dados);

        return $this->ia->pedir((int) $os->business_id, 'oficina.'.$tarefa, fn () => (new LeitorDaOficinaAgent($tarefa, (int) $os->business_id))->prompt("DADOS\n{$dados}\nFIM DOS DADOS", $anexos));
    }

    private function semDadosPessoais(ServiceOrder $os, string $texto): string
    {
        $nomes = array_filter([$os->contact?->getAttribute('name'), $os->vehicle?->getAttribute('plate'), $os->vehicle?->getAttribute('secondary_plate')]);
        $texto = str_ireplace($nomes, '[dado omitido]', $texto);

        return $this->sigilo->redact((string) preg_replace('/\b[A-Z]{3}-?\d[A-Z0-9]\d{2}\b/i', '[placa]', $texto));
    }

    /** Queixa, carro e o que a vistoria achou. */
    private function achados(ServiceOrder $os): string
    {
        $v = $os->vehicle;
        $itens = OaInspectionItem::query()->where('business_id', $os->business_id)->where('service_order_id', $os->id)->orderBy('id')->get(['descricao', 'severity', 'recomendacao']);
        if (trim((string) $os->notes) === '' && $itens->isEmpty()) {
            throw new RegraDaOficina('Escreva a queixa ou faça a vistoria antes de pedir a sugestão.');
        }

        return 'Carro: '.trim($v?->getAttribute('brand').' '.$v?->getAttribute('model').' '.$v?->getAttribute('model_year')).($os->mileage_at_service ? ", {$os->mileage_at_service} km" : '')
            ."\nQueixa: ".$os->notes.$itens->map(fn (OaInspectionItem $i) => "\nVistoria ({$i->severity}): {$i->descricao} {$i->recomendacao}")->implode('');
    }

    private function historico(ServiceOrder $os): string
    {
        $visitas = ServiceOrder::query()->with('items')->where('business_id', $os->business_id)->where('vehicle_id', $os->vehicle_id)->where('id', '!=', $os->id)
            ->whereIn('status', ['concluida', 'entregue'])->orderByDesc('id')->limit(10)->get();
        $recusados = $this->orcamento->recusados((int) $os->business_id, (int) $os->vehicle_id)->pluck('descricao')->all();
        if ($visitas->isEmpty() && $recusados === []) {
            throw new RegraDaOficina('Este carro ainda não tem histórico aqui.');
        }

        return $visitas->map(fn (ServiceOrder $o) => $o->completed_at?->format('d/m/Y').($o->mileage_at_service ? " com {$o->mileage_at_service} km" : '').': '.$o->notes.'. Feito: '.$o->items->pluck('descricao')->implode(', '))->implode("\n")
            .($recusados === [] ? '' : "\nRecusado: ".implode(', ', $recusados))
            .collect(app(PrevisaoDeManutencao::class)->proximas((int) $os->business_id, 0, (int) $os->vehicle_id))->map(fn (array $p) => "\nVencido: {$p['descricao']}")->implode('');
    }

    private function situacao(ServiceOrder $os): string
    {
        return 'Situação: '.(ServiceOrder::ROTULOS_DE_STATUS[$os->status] ?? $os->status).'. Etapa: '.(DB::table('sale_process_stages')->where('id', $os->current_stage_id)->value('name') ?? 'não informada')
            .'. Previsão de entrega: '.($os->expected_completion?->format('d/m/Y H:i') ?? 'não informada').'. Orçamento: '.['none' => 'não enviado', 'pending' => 'esperando a resposta do cliente', 'approved' => 'aprovado', 'declined' => 'recusado'][$os->approval_state].'.';
    }

    private function servicosDaCasa(int $businessId): string
    {
        return "SERVIÇOS DA CASA\n".$this->orcamento->servicos($businessId)->take(200)->map(fn (object $s) => "{$s->id}: {$s->nome}")->implode("\n");
    }

    /** @return list<array{id:int,nome:string,total:float,motivo:string}> */
    private function soDaCasa(ServiceOrder $os, mixed $sugeridos): array
    {
        $casa = $this->orcamento->servicos((int) $os->business_id)->keyBy('id');

        return collect((array) $sugeridos)->filter(fn ($s) => isset($casa[$s['id'] ?? 0]))->unique('id')
            ->map(fn ($s) => ['id' => (int) $s['id'], 'nome' => (string) $casa[$s['id']]->nome, 'total' => (float) $casa[$s['id']]->total, 'motivo' => (string) ($s['motivo'] ?? '')])->values()->take(10)->all();
    }

    /** @return list<array{os:int,placa:?string,servico:?string,desde:?string}> */
    private function ordens(int $businessId, string $situacao, ?int $dias, ?string $termo): array
    {
        $desde = match ($situacao) {
            'prontas' => 'completed_at', 'entregues' => 'delivered_at', 'atrasadas' => 'expected_completion', 'esperando_cliente' => 'approval_requested_at', default => 'entered_at',
        };
        $q = ServiceOrder::query()->with('vehicle:id,plate')->where('business_id', $businessId);
        match ($situacao) {
            'prontas' => $q->where('status', 'concluida')->whereNull('delivered_at'),
            'entregues' => $q->where('status', 'entregue'),
            'atrasadas' => $q->whereNotIn('status', ['concluida', 'entregue', 'cancelada'])->where('expected_completion', '<', now()),
            'esperando_cliente' => $q->whereIn('id', array_column(app(\Modules\OficinaAuto\Services\AprovacoesDaOficina::class)->listar($businessId)['esperando'], 'id')),
            'esperando_peca' => $q->whereIn('current_stage_id', DB::table('sale_process_stages as s')->join('sale_processes as p', 'p.id', '=', 's.process_id')->where('p.business_id', $businessId)->where('s.key', 'aguardando_pecas')->pluck('s.id')),
            default => $q->whereNotIn('status', ['concluida', 'entregue', 'cancelada']),
        };
        $dias === null ?: $q->where($desde, '<=', now()->subDays($dias));
        $termo === null ?: $q->where(fn ($w) => $w->where('notes', 'like', $l = '%'.addcslashes($termo, '%_\\').'%')->orWhereHas('items', fn ($i) => $i->where('descricao', 'like', $l))->orWhereHas('vehicle', fn ($v) => $v->where('model', 'like', $l)));

        return array_values($q->orderBy($desde)->limit(50)->get()->map(fn (ServiceOrder $o) => ['os' => (int) $o->id, 'placa' => $o->vehicle?->getAttribute('plate'), 'servico' => $o->notes, 'desde' => $o->getAttribute($desde)?->toDateString()])->all());
    }
}

<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Instalacao;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Events\InstalacaoAgendada;

/**
 * Remarcar, cancelar e registrar que a instalação não saiu como combinado (US-COMVIS-025).
 *
 *  remarcar     agendada | aguardando nova data → agendada, na janela nova (mesma regra de conflito da agenda)
 *  cancelar     agendada | aguardando nova data → cancelada
 *  improdutiva  a equipe foi e não instalou      → aguardando nova data; se a causa foi do cliente, guarda o
 *               valor da visita a cobrar, que entra na venda da OS como serviço
 *  incompleta   instalou parte                   → aguardando nova data, com o que ficou faltando
 *
 * "Aguardando nova data" libera equipe e veículo e continua segurando a entrega da OS. Toda mudança grava uma
 * linha em `comvis_os_mudancas` com motivo, causa e quem fez. Nenhum preço do orçamento muda.
 *
 * Tier 0 (ADR 0093): tudo filtra o `$businessId`; instalação de outra empresa = ModelNotFoundException.
 */
final class MudancaDaInstalacao
{
    private const MUDA_DE_DATA = ['agendada', 'aguardando_reagendamento'];

    public function __construct(private readonly AgendaInstalacao $agenda) {}

    /** @throws \DomainException|ModelNotFoundException */
    public function remarcar(int $businessId, int $id, CarbonInterface $inicio, CarbonInterface $fim, string $motivo, string $responsavel, ?int $userId, ?string $endereco = null, bool $avisar = false): Instalacao
    {
        if ($fim <= $inicio) {
            throw new \DomainException('O fim da instalação tem que ser depois do início.');
        }
        if ($inicio->lt(Carbon::today())) { // mesma regra do agendamento (UC-CVJOR-06): hoje vale
            throw new \DomainException('A nova data já passou. Escolha hoje ou um dia à frente.');
        }
        $instalacao = DB::transaction(function () use ($businessId, $id, $inicio, $fim, $motivo, $responsavel, $userId, $endereco) {
            $i = $this->travar($businessId, $id, self::MUDA_DE_DATA, 'remarcada');
            app(PendenciasDaOs::class)->exigirParaAgendar($businessId, (int) $i->os_id, $inicio, $fim);
            app(TreinamentosDaEquipe::class)->exigir($businessId, array_map('intval', (array) $i->equipe_user_ids_json), (array) $i->exige_json, $fim);
            $this->agenda->exigirJanela($businessId, $inicio, $fim, array_map('intval', (array) $i->equipe_user_ids_json), $i->veiculo, (int) $i->id);
            app(PendenciasDaOs::class)->novaIda($businessId, $i);
            $antes = $this->janela($i);
            $i->forceFill(['data_agendada' => $inicio, 'data_fim' => $fim, 'status' => 'agendada']);
            if (($novo = AgendaInstalacao::texto($endereco)) !== null) {
                $i->endereco_json = ['texto' => $novo] + ($i->endereco_json ?? []);
            }
            $i->save();
            $this->registrar($i, 'instalacao_remarcada', $motivo, $responsavel, 0, ['de' => $antes, 'para' => $this->janela($i)], $userId);

            return $i;
        });
        if ($avisar) { // só quando quem remarcou pediu: a mensagem sai para o cliente
            InstalacaoAgendada::dispatch($businessId, (int) $instalacao->id);
        }

        return $instalacao;
    }

    public function cancelar(int $businessId, int $id, string $motivo, string $responsavel, ?int $userId): Instalacao
    {
        return DB::transaction(function () use ($businessId, $id, $motivo, $responsavel, $userId) {
            $i = $this->travar($businessId, $id, self::MUDA_DE_DATA, 'cancelada');
            $antes = $this->janela($i);
            $i->forceFill(['status' => 'cancelada'])->save();
            $this->registrar($i, 'instalacao_cancelada', $motivo, $responsavel, 0, ['de' => $antes], $userId);

            return $i;
        });
    }

    /**
     * @param  string|int|float  $valorCobrar  só aceito quando a causa foi do cliente
     * @param  int  $minutos  tempo perdido, para a ida que não teve chegada registrada: sem ele a viagem perdida não custa nada
     */
    public function naoDeu(int $businessId, int $id, bool $instalouParte, string $motivo, string $responsavel, string|int|float $valorCobrar, ?int $userId, int $minutos = 0): Instalacao
    {
        $valor = round((float) $valorCobrar, 2, PHP_ROUND_HALF_UP);
        if ($valor < 0) {
            throw new \DomainException('O valor da visita não pode ser negativo.');
        }
        if ($valor > 0 && $responsavel !== 'cliente') {
            throw new \DomainException('Só dá para cobrar a visita quando a causa foi do cliente.');
        }

        return DB::transaction(function () use ($businessId, $id, $instalouParte, $motivo, $responsavel, $valor, $userId, $minutos) {
            $i = $this->travar($businessId, $id, ['agendada', 'em_execucao'], 'marcada como não concluída');
            if ($i->data_agendada !== null && Carbon::parse($i->data_agendada) > Carbon::now()) {
                throw new \DomainException('A instalação ainda não começou: remarque ou cancele.');
            }
            $antes = $this->janela($i);
            if ($i->chegada_em !== null && $i->saida_em === null) { // a ida perdida também custa: fecha a contagem dela
                app(EquipeDeRua::class)->encerrarIda($businessId, $i);
            } elseif ($minutos > 0) {
                $i->minutos_no_local = (int) $i->minutos_no_local + min(EquipeDeRua::MAXIMO_POR_IDA, $minutos);
            }
            $i->forceFill(['status' => 'aguardando_reagendamento'])->save();
            $this->registrar($i, $instalouParte ? 'instalacao_incompleta' : 'visita_improdutiva', $motivo, $responsavel, $valor, ['de' => $antes], $userId);

            return $i;
        });
    }

    /** @param list<string> $permitidos */
    private function travar(int $businessId, int $id, array $permitidos, string $acao): Instalacao
    {
        $i = Instalacao::query()->where('cv_instalacoes.business_id', $businessId)->whereNotNull('os_id')->whereKey($id)->lockForUpdate()->first()
            ?? throw (new ModelNotFoundException)->setModel(Instalacao::class, [$id]);
        if (! in_array($i->status, $permitidos, true)) {
            $nome = ['concluida' => 'já foi concluída', 'cancelada' => 'está cancelada', 'em_execucao' => 'está em andamento',
                'aguardando_reagendamento' => 'está aguardando nova data'][$i->status] ?? "está {$i->status}";
            throw new \DomainException("A instalação {$nome} e não pode ser {$acao}.");
        }

        return $i;
    }

    /** @return array{inicio: string|null, fim: string|null} */
    private function janela(Instalacao $i): array
    {
        $f = fn ($v) => $v === null ? null : Carbon::parse($v)->toIso8601String();

        return ['inicio' => $f($i->data_agendada), 'fim' => $f($i->data_fim)];
    }

    private function registrar(Instalacao $i, string $tipo, string $motivo, string $responsavel, float $valor, array $dados, ?int $userId): void
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \DomainException('Conte o motivo.');
        }
        if (! in_array($responsavel, MudancaDaOs::RESPONSAVEIS, true)) {
            throw new \DomainException('Diga de quem foi a causa: cliente, gráfica ou clima.');
        }
        MudancaDaOs::create([
            'business_id' => (int) $i->business_id, 'os_id' => (int) $i->os_id, 'instalacao_id' => (int) $i->id, 'tipo' => $tipo,
            'motivo' => mb_substr($motivo, 0, 500), 'responsavel' => $responsavel, 'valor_cobrar' => $valor, 'dados_json' => $dados, 'user_id' => $userId,
        ]);
    }
}

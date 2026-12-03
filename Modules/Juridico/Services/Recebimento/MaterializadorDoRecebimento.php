<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Recebimento;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\EventoFuncional;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Services\RegistroDeAcesso;
use Modules\NucleoPaciente\Entities\Recebimento;
use Modules\NucleoPaciente\Entities\RecursoFhir;

/**
 * Grava no caso do escritório o histórico que o cliente enviou pelo NucleoPaciente (US-JURIDICO-015 · ADR 0459 D2/D6).
 *
 * Só entra recebimento ACEITO, da mesma empresa do caso e vinculado ao cliente do caso (o `paciente_id` do aceite é o
 * contact do caso). Lê os recursos FHIR que o próprio NucleoPaciente materializou no aceite (np_recursos_fhir), sempre
 * filtrados pela empresa do caso — nunca o pacote de outra empresa. Recusado, pendente ou de outro cliente: nada grava.
 *
 * Provas entram com `origem = pacote` ("Enviada pelo cliente") e leitura `lida` (texto do próprio recurso, a conferir
 * pelo advogado). O id do recebimento fica em jr_acessos (`caso_alterado`, evento `historico_recebido`), que também é o
 * que torna a gravação idempotente: o mesmo recebimento nunca entra duas vezes em caso nenhum da empresa.
 */
class MaterializadorDoRecebimento
{
    public const EVENTO = 'historico_recebido';

    public const OK = 'ok';

    public const JA_IMPORTADO = 'ja_importado';

    public const NAO_ACEITO = 'nao_aceito';

    public const OUTRO_CLIENTE = 'outro_cliente';

    public function __construct(private readonly RegistroDeAcesso $registro) {}

    /**
     * @return array{situacao: string, provas: int, eventos: int, registros: int, documentos: int}
     */
    public function materializar(Caso $caso, int $recebimentoId, ?Authenticatable $user): array
    {
        $vazio = ['provas' => 0, 'eventos' => 0, 'registros' => 0, 'documentos' => 0];
        $biz = (int) $caso->business_id;

        return DB::transaction(function () use ($caso, $recebimentoId, $user, $biz, $vazio) {
            // Serializa importações do mesmo caso (o aceite do NucleoPaciente e a tela podem chegar juntos).
            Caso::query()->where('business_id', $biz)->whereKey($caso->id)->lockForUpdate()->first();

            if ($this->jaImportado($biz, $recebimentoId)) {
                return ['situacao' => self::JA_IMPORTADO] + $vazio;
            }
            $r = Recebimento::query()->where('business_id', $biz)->whereKey($recebimentoId)->first();
            if ($r === null || $r->situacao !== 'aceito') {
                return ['situacao' => self::NAO_ACEITO] + $vazio;
            }
            if ((int) $r->paciente_id !== (int) $caso->contact_id) {
                return ['situacao' => self::OUTRO_CLIENTE] + $vazio;
            }

            $recursos = RecursoFhir::query()->where('business_id', $biz)->where('recebimento_id', $r->id)
                ->whereNotIn('resource_type', ['Patient', 'Provenance'])->orderBy('id')->get()
                ->map(fn (RecursoFhir $f) => (array) json_decode($f->recurso, true))
                ->filter(fn (array $rec) => $rec !== [])->values()->all();

            $contagem = $this->gravar($caso, $recursos);
            $this->registro->doCaso($caso, $user, 'caso_alterado', [
                'evento' => self::EVENTO, 'origem' => 'nucleopaciente', 'recebimento_id' => (int) $r->id,
                'provas' => $contagem['provas'], 'eventos' => $contagem['eventos'],
            ]);

            return ['situacao' => self::OK] + $contagem;
        });
    }

    /** O recebimento já entrou em algum caso desta empresa. */
    public function jaImportado(int $biz, int $recebimentoId): bool
    {
        return Acesso::query()->where('business_id', $biz)->where('acao', 'caso_alterado')
            ->where('detalhes->evento', self::EVENTO)->where('detalhes->recebimento_id', $recebimentoId)->exists();
    }

    /**
     * @param  list<array<string, mixed>>  $recursos
     * @return array{provas: int, eventos: int, registros: int, documentos: int}
     */
    private function gravar(Caso $caso, array $recursos): array
    {
        $provas = 0;
        $eventos = 0;
        $diario = [];
        $documentos = 0;

        foreach ($recursos as $r) {
            $tipo = (string) ($r['resourceType'] ?? '');
            $data = ResumoDoPacote::data($r);
            $texto = ResumoDoPacote::texto($r);

            if ($tipo === 'Observation') {
                $diario[] = ['data' => $data, 'texto' => $texto];
            } elseif ($tipo === 'QuestionnaireResponse') {
                $this->prova($caso, 'escala', $this->tituloEscala($r), $data, $texto);
                $provas++;
            } elseif ($tipo === 'DocumentReference') {
                $titulo = (string) ($r['type']['text'] ?? ($r['description'] ?? 'Documento enviado pelo cliente'));
                $this->prova($caso, ResumoDoPacote::tipoDoDocumento($r), $titulo, $data, $texto);
                $provas++;
                $documentos++;
            } elseif (in_array($tipo, ['Encounter', 'Condition'], true) && $data !== null) {
                // Sem data o evento não entra na linha do tempo: data inventada engana a perícia.
                $this->evento($caso, 'clinico', $data, $texto, null);
                $eventos++;
            }
        }

        if ($diario !== []) {
            $datas = array_values(array_filter(array_column($diario, 'data')));
            sort($datas);
            $ate = $datas === [] ? null : $datas[count($datas) - 1];
            $linhas = implode("\n", array_column($diario, 'texto'));
            $prova = $this->prova($caso, 'diario', 'Diário de dor e função', $ate, $linhas);
            $provas++;
            if ($datas !== []) {
                $periodo = ResumoDoPacote::periodo($datas[0], $ate);
                $n = count($diario);
                $this->evento($caso, 'funcional', $datas[0], "Diário de dor e função: {$n} ".($n === 1 ? 'registro' : 'registros')." ({$periodo['rotulo']})", (int) $prova->id);
                $eventos++;
            }
        }

        return ['provas' => $provas, 'eventos' => $eventos, 'registros' => count($diario), 'documentos' => $documentos];
    }

    private function prova(Caso $caso, string $tipo, string $titulo, ?string $data, string $texto): Prova
    {
        return Prova::query()->create([
            'business_id' => $caso->business_id,
            'caso_id' => $caso->id,
            'tipo' => $tipo,
            'titulo' => mb_substr(trim($titulo) === '' ? 'Documento enviado pelo cliente' : trim($titulo), 0, 160),
            'origem' => 'pacote',
            'data_documento' => $data,
            'texto_lido' => $texto === '' ? null : $texto,
            'leitura' => $texto === '' ? 'pendente' : 'lida',
        ]);
    }

    private function evento(Caso $caso, string $tipo, string $data, string $descricao, ?int $provaId): void
    {
        EventoFuncional::query()->create([
            'business_id' => $caso->business_id,
            'caso_id' => $caso->id,
            'data' => $data,
            'tipo' => $tipo,
            'descricao' => $descricao,
            'marco' => false,
            'prova_id' => $provaId,
        ]);
    }

    /** @param array<string, mixed> $r */
    private function tituloEscala(array $r): string
    {
        $url = (string) ($r['questionnaire'] ?? '');
        $nome = explode('|', substr($url, (int) strrpos($url, '/') + 1))[0];

        return $nome === '' ? 'Escala' : 'Escala '.strtoupper($nome);
    }
}

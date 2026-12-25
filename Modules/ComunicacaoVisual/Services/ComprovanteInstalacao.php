<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Contracts\Arquivos\AnexosDoApp;
use App\Support\AssinaturaPng;
use App\Support\BR\FaixaDoCep;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\ComunicacaoVisual\Entities\Instalacao;
use Modules\ComunicacaoVisual\Entities\InstalacaoComprovante;
use Modules\ComunicacaoVisual\Events\InstalacaoConcluida;

/**
 * Comprovante da instalação de campo — US-COMVIS-007 · UC-PCV-25 (1a: gravar; a tela e o protocolo PDF vêm depois).
 *
 * A instalação só conclui com foto antes, foto depois e a assinatura do cliente. Foto pode ser refeita
 * enquanto a instalação está aberta (vale a mais nova); a assinatura é colhida uma vez e não se troca.
 * Concluída ou cancelada, não recebe mais nada.
 * Concluir dispara `InstalacaoConcluida` com o link público do protocolo (o módulo Whatsapp manda ao cliente).
 *
 * Os arquivos vão para o módulo Arquivos pelo contrato do núcleo (`AnexosDoApp`), anexados à linha do
 * comprovante. Sem o módulo carregado o contrato devolve null e o envio é recusado — o comprovante nunca
 * fica sem o arquivo.
 *
 * Tier 0 (ADR 0093): toda consulta filtra o business_id recebido; instalação de outra empresa = não encontrada.
 * Violação de regra → \DomainException (a mensagem vai para a tela); instalação alheia → ModelNotFoundException.
 */
class ComprovanteInstalacao
{
    public const FOTOS = ['foto_antes', 'foto_depois'];

    public const EXTENSOES_FOTO = ['jpg', 'jpeg', 'png', 'webp', 'heic'];

    public function __construct(private readonly AnexosDoApp $anexos) {}

    /**
     * @return array{foto_antes: bool, foto_depois: bool, assinatura: array{assinado_por: ?string, em: string}|null,
     *               status: string, pode_concluir: bool}
     */
    public function estado(int $businessId, int $instalacaoId): array
    {
        $instalacao = $this->instalacao($businessId, $instalacaoId);
        $tem = $this->presentes($businessId, $instalacao->id);
        $ass = $tem['assinatura'] ?? null;

        return [
            'foto_antes' => isset($tem['foto_antes']),
            'foto_depois' => isset($tem['foto_depois']),
            'assinatura' => $ass === null ? null : ['assinado_por' => $ass->assinado_por, 'em' => (string) $ass->created_at],
            'status' => $instalacao->status,
            'pode_concluir' => $this->aberta($instalacao) && count($tem) === 3,
        ];
    }

    /**
     * Cabeçalho da instalação para a tela e o protocolo: OS, cliente e endereço do cliente (pelo orçamento
     * que virou a OS), horários, equipe, veículo e estado. Instalação de outra empresa → ModelNotFoundException.
     *
     * @return array{id: int, os_numero: ?string, cliente: ?string, telefone: ?string, endereco: ?string, inicio: ?string, fim: ?string,
     *               realizada: ?string, equipe: list<string>, veiculo: ?string, status: string}
     */
    public function cabecalho(int $businessId, int $instalacaoId): array
    {
        $linha = DB::table('cv_instalacoes as i')
            ->leftJoin('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->where('o.business_id', $businessId))
            ->leftJoin('comvis_orcamentos as orc', fn ($j) => $j->on('orc.id', '=', 'o.orcamento_id')->where('orc.business_id', $businessId))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'orc.contato_id')->where('c.business_id', $businessId))
            ->where('i.business_id', $businessId)
            ->whereNull('i.deleted_at')
            ->where('i.id', $instalacaoId)
            ->first(['i.id', 'o.id as os_id', 'o.numero as os_numero', 'c.name as cliente', 'c.mobile', 'c.address_line_1', 'c.address_line_2',
                'c.numero', 'c.neighborhood', 'c.city', 'c.state', 'i.data_agendada', 'i.data_fim', 'i.data_realizada', 'i.equipe_user_ids_json',
                'i.veiculo', 'i.status', 'i.endereco_json', 'i.parceiro_id']);
        if ($linha === null) {
            throw (new ModelNotFoundException)->setModel(Instalacao::class, [$instalacaoId]);
        }

        $equipe = array_map('intval', json_decode((string) $linha->equipe_user_ids_json, true) ?: []);
        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $equipe)
            ->get(['first_name', 'last_name'])->map(fn ($u) => trim($u->first_name.' '.$u->last_name))->values()->all();
        $endereco = implode(' — ', array_filter([
            // O cadastro guarda número e bairro à parte da rua: sem eles o instalador (e o mapa) não acha a porta.
            implode(', ', array_filter([$linha->address_line_1, $linha->numero, FaixaDoCep::tirar($linha->address_line_2), $linha->neighborhood])),
            implode('/', array_filter([$linha->city, $linha->state])),
        ]));
        $daLoja = json_decode((string) $linha->endereco_json, true) ?: []; // US-COMVIS-073: loja da campanha tem o endereço dela
        $endereco = trim((string) ($daLoja['texto'] ?? '')) !== '' ? EnderecoDoCliente::semFaixa($daLoja['texto']) : $endereco;
        if ($linha->parceiro_id !== null) {
            $nomes = array_filter([DB::table('comvis_parceiros')->where('business_id', $businessId)->where('id', $linha->parceiro_id)->value('nome')]);
        }
        $iso = fn ($v) => $v !== null ? Carbon::parse($v)->toIso8601String() : null;

        return [
            'id' => (int) $linha->id,
            // UC-CVOSF-06: a tela do instalador leva à ficha da OS (só OS desta empresa; o join já filtra).
            'os_id' => $linha->os_id !== null ? (int) $linha->os_id : null,
            'os_numero' => $linha->os_numero,
            'cliente' => ($daLoja['loja'] ?? null) ? $linha->cliente.' · '.$daLoja['loja'] : $linha->cliente,
            'telefone' => ($daLoja['telefone'] ?? null) ?: ($linha->mobile ?: null),
            'endereco' => $endereco !== '' ? $endereco : null,
            'inicio' => $iso($linha->data_agendada),
            'fim' => $iso($linha->data_fim),
            'realizada' => $iso($linha->data_realizada),
            'equipe' => $nomes,
            'veiculo' => $linha->veiculo,
            'status' => $linha->status,
        ];
    }

    /**
     * O comprovante mais novo de cada tipo, com o id do arquivo dele no módulo Arquivos.
     *
     * @return array<string, object{id: int, tipo: string, arquivo_id: int, assinado_por: ?string, consentimento_em: ?string, created_at: string}>
     */
    public function ultimos(int $businessId, int $instalacaoId): array
    {
        return $this->presentes($businessId, $this->instalacao($businessId, $instalacaoId)->id);
    }

    public function foto(int $businessId, int $instalacaoId, string $tipo, UploadedFile $arquivo, ?int $userId): void
    {
        if (! in_array($tipo, self::FOTOS, true)) {
            throw new \DomainException('Tipo de foto inválido: use foto_antes ou foto_depois.');
        }
        if (! in_array(strtolower($arquivo->getClientOriginalExtension()), self::EXTENSOES_FOTO, true)) {
            throw new \DomainException('A foto precisa ser uma imagem ('.implode(', ', self::EXTENSOES_FOTO).').');
        }
        $this->gravar($businessId, $instalacaoId, ['tipo' => $tipo, 'user_id' => $userId], $arquivo);
    }

    public function assinatura(int $businessId, int $instalacaoId, string $dataUrl, string $assinadoPor, bool $consentimento, ?int $userId): void
    {
        $nome = trim($assinadoPor);
        if ($nome === '') {
            throw new \DomainException('Informe o nome de quem assinou.');
        }
        if (! $consentimento) {
            throw new \DomainException('Sem o aceite do cliente para guardar a assinatura, ela não é gravada (LGPD).');
        }
        $this->exigirAssinaturaDoCliente($businessId, $instalacaoId, $nome);
        $png = AssinaturaPng::decodificar($dataUrl);
        if ($png === null) {
            throw new \DomainException('Assinatura inválida: envie o desenho em PNG de até 200 KB.');
        }
        $caminho = tempnam(sys_get_temp_dir(), 'cvass');
        try {
            file_put_contents($caminho, $png);
            $arquivo = new UploadedFile($caminho, 'assinatura-instalacao-'.$instalacaoId.'.png', 'image/png', null, true);
            $this->gravar($businessId, $instalacaoId, ['tipo' => 'assinatura', 'assinado_por' => mb_substr($nome, 0, 120),
                'consentimento_em' => now(), 'user_id' => $userId], $arquivo);
        } finally {
            @unlink($caminho);
        }
    }

    public function concluir(int $businessId, int $instalacaoId): void
    {
        DB::transaction(function () use ($businessId, $instalacaoId) {
            $instalacao = $this->instalacao($businessId, $instalacaoId, true);
            $this->exigirAberta($instalacao);
            if ($instalacao->os_id !== null) {
                app(PendenciasDaOs::class)->exigirParaConcluir($businessId, (int) $instalacao->id);
                if ($instalacao->parceiro_id !== null && $instalacao->data_agendada !== null && $instalacao->data_agendada->copy()->startOfDay()->gt(Carbon::today())) {
                    throw new \DomainException('Este serviço está marcado para '.$instalacao->data_agendada->format('d/m').'. Só dá para concluir a partir desse dia.');
                }
                if ($instalacao->ida === 'instalacao') {
                    app(EquipeDeRua::class)->exigirPronta($businessId, (int) $instalacao->os_id, $instalacao->parceiro_id !== null);
                }
            }
            $falta = array_diff(InstalacaoComprovante::TIPOS, array_keys($this->presentes($businessId, $instalacao->id)));
            if ($falta !== []) {
                $nomes = ['foto_antes' => 'foto antes', 'foto_depois' => 'foto depois', 'assinatura' => 'assinatura do cliente'];
                throw new \DomainException('Para concluir falta: '.implode(', ', array_map(fn ($t) => $nomes[$t], $falta)).'.');
            }
            if ($instalacao->chegada_em !== null && $instalacao->saida_em === null) { // US-COMVIS-064: concluir encerra a ida
                app(EquipeDeRua::class)->encerrarIda($businessId, $instalacao);
            }
            $instalacao->forceFill(['status' => 'concluida', 'data_realizada' => now()])->save();
        });

        // Depois do commit: quem ouve (o protocolo ao cliente) nunca vê uma conclusão que não foi gravada.
        // A instalação já está concluída: falha no aviso vira log, nunca erro para o instalador.
        try {
            InstalacaoConcluida::dispatch($businessId, $instalacaoId,
                app(ProtocoloInstalacao::class)->linkPublico($businessId, $instalacaoId),
                max(1, (int) config('comunicacao-visual.protocolo_link_dias', 7)));
        } catch (\Throwable $e) {
            Log::warning('[comvis.instalacao_concluida] aviso ao cliente não saiu', [
                'business_id' => $businessId, 'instalacao_id' => $instalacaoId, 'erro' => $e::class,
            ]);
        }
    }

    /** No serviço do terceirizado quem assina é o cliente: o nome de quem instalou não vale. */
    private function exigirAssinaturaDoCliente(int $businessId, int $instalacaoId, string $nome): void
    {
        $parceiro = $this->instalacao($businessId, $instalacaoId)->parceiro_id;
        if ($parceiro === null) {
            return;
        }
        $chave = fn (?string $v) => (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower(\Illuminate\Support\Str::ascii((string) $v)));
        if ($chave($nome) === $chave(DB::table('comvis_parceiros')->where('business_id', $businessId)->where('id', $parceiro)->value('nome'))) {
            throw new \DomainException('Quem assina é o cliente que recebeu o serviço, não quem instalou.');
        }
    }

    /** @param array<string, mixed> $campos */
    private function gravar(int $businessId, int $instalacaoId, array $campos, UploadedFile $arquivo): void
    {
        DB::transaction(function () use ($businessId, $instalacaoId, $campos, $arquivo) {
            $instalacao = $this->instalacao($businessId, $instalacaoId, true);
            $this->exigirAberta($instalacao);
            if ($campos['tipo'] === 'assinatura' && isset($this->presentes($businessId, $instalacao->id)['assinatura'])) {
                throw new \DomainException('A assinatura desta instalação já foi colhida e não pode ser trocada.');
            }
            $linha = InstalacaoComprovante::query()->create($campos + ['business_id' => $businessId, 'instalacao_id' => $instalacao->id]);
            if ($this->anexos->anexar($businessId, InstalacaoComprovante::class, $linha->id, $arquivo) === null) {
                throw new \DomainException('O módulo Arquivos não está ativo nesta empresa: o comprovante não foi gravado.');
            }
        });
    }

    /**
     * Comprovantes com arquivo ativo, o mais novo de cada tipo.
     *
     * @return array<string, object>
     */
    private function presentes(int $businessId, int $instalacaoId): array
    {
        $linhas = DB::table('cv_instalacao_comprovantes as c')
            ->join('arquivos as f', function ($j) {
                $j->on('f.arquivable_id', '=', 'c.id')->where('f.arquivable_type', '=', InstalacaoComprovante::class);
            })
            ->where('c.business_id', $businessId)->where('f.business_id', $businessId)
            ->where('c.instalacao_id', $instalacaoId)->whereNull('f.deleted_at')
            ->orderBy('c.id')->orderBy('f.id')
            ->get(['c.id', 'c.tipo', 'f.id as arquivo_id', 'c.assinado_por', 'c.consentimento_em', 'c.created_at']);

        $por = [];
        foreach ($linhas as $l) {
            $por[$l->tipo] = $l;
        }

        return $por;
    }

    private function instalacao(int $businessId, int $id, bool $travar = false): Instalacao
    {
        $q = Instalacao::query()->where('cv_instalacoes.business_id', $businessId)->whereKey($id);

        return ($travar ? $q->lockForUpdate() : $q)->first() ?? throw (new ModelNotFoundException)->setModel(Instalacao::class, [$id]);
    }

    private function aberta(Instalacao $instalacao): bool
    {
        return ! in_array($instalacao->status, ['concluida', 'cancelada'], true);
    }

    private function exigirAberta(Instalacao $instalacao): void
    {
        if (! $this->aberta($instalacao)) {
            $nome = ['concluida' => 'concluída', 'cancelada' => 'cancelada'][$instalacao->status] ?? $instalacao->status;
            throw new \DomainException('A instalação está '.$nome.' e não recebe mais comprovante.');
        }
    }
}

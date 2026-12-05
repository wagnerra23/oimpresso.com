<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\Processo;
use Modules\Associacoes\Entities\ProcessoEvento;
use Modules\Associacoes\Entities\ProcessoModelo;

/**
 * Motor de processos (US-ASSOC-008 · ADR 0463 D4): modelo = etapas (nome + prazo em dias), checklist de
 * documentos (tipos do {@see CatalogoDeDocumentos}), responsável e prazo; cada pedido aberto é uma
 * instância com linha do tempo. Processo novo é CADASTRO (tela), não código. O atraso avisa e não trava:
 * avançar, anotar e concluir valem com etapa atrasada.
 *
 * Modelos prontos (US-ASSOC-009 e 012): cadastros oficiais da associação (SIGEF, Transferegov, conselho
 * municipal, utilidade pública) e pedidos de direito da associada (IPVA/ICMS, CNH, INSS, passe livre,
 * cota), cada um com o documento de apoio do site. Instalar é idempotente por (empresa, chave).
 *
 * Toda leitura e escrita leva a empresa explícita (ADR 0093). Nada de saúde: laudo e exame no
 * checklist aparecem como "fica no app de saúde da pessoa", nunca como arquivo aqui.
 */
final class MotorDeProcessos
{
    /** @return array<string, array{nome: string, categoria: string, descricao: string, etapas: list<array{nome: string, prazo_dias: int|null}>, documentos: list<string>, modelo_url: string|null}> */
    public static function modelosProntos(): array
    {
        $e = static fn (string $nome, ?int $dias = null) => ['nome' => $nome, 'prazo_dias' => $dias];

        return [
            'sigef' => ['nome' => 'Cadastro no SIGEF (Santa Catarina)', 'categoria' => 'cadastro_oficial', 'descricao' => 'Cadastro da entidade no sistema de convênios do Estado.',
                'etapas' => [$e('Reunir os documentos', 15), $e('Cadastrar no sistema', 15), $e('Análise do órgão', 30), $e('Cadastro aprovado')],
                'documentos' => ['estatuto', 'ata_diretoria', 'relacao_dirigentes', 'certidao_federal', 'certidao_estadual', 'comprovante_endereco'], 'modelo_url' => null],
            'transferegov' => ['nome' => 'Cadastro no Transferegov', 'categoria' => 'cadastro_oficial', 'descricao' => 'Cadastro federal para receber emendas e convênios da União.',
                'etapas' => [$e('Reunir os documentos', 15), $e('Cadastrar no Transferegov', 15), $e('Validação do cadastro', 30), $e('Cadastro habilitado')],
                'documentos' => ['estatuto', 'ata_diretoria', 'relacao_dirigentes', 'certidao_federal', 'certidao_fgts', 'certidao_trabalhista', 'conta_bancaria'], 'modelo_url' => null],
            'conselho_municipal' => ['nome' => 'Inscrição em conselho municipal', 'categoria' => 'cadastro_oficial', 'descricao' => 'Conselho de saúde ou de assistência social do município.',
                'etapas' => [$e('Reunir os documentos', 15), $e('Protocolar no conselho', 15), $e('Visita ou análise', 45), $e('Inscrição aprovada')],
                'documentos' => ['estatuto', 'ata_diretoria', 'relatorio_anual'], 'modelo_url' => null],
            'utilidade_publica_municipal' => ['nome' => 'Utilidade pública municipal', 'categoria' => 'cadastro_oficial', 'descricao' => 'Título de utilidade pública dado por lei municipal.',
                'etapas' => [$e('Reunir os documentos', 15), $e('Pedido a um vereador', 30), $e('Votação na câmara', 90), $e('Lei publicada')],
                'documentos' => ['estatuto', 'ata_diretoria', 'relatorio_anual', 'certidao_municipal'], 'modelo_url' => null],
            'utilidade_publica_estadual' => ['nome' => 'Utilidade pública estadual', 'categoria' => 'cadastro_oficial', 'descricao' => 'Título de utilidade pública dado por lei estadual.',
                'etapas' => [$e('Reunir os documentos', 15), $e('Pedido a um deputado', 30), $e('Votação na assembleia', 120), $e('Lei publicada')],
                'documentos' => ['estatuto', 'ata_diretoria', 'relatorio_anual', 'certidao_estadual'], 'modelo_url' => null],
            'direito_ipva_icms' => ['nome' => 'Isenção de IPVA e ICMS no carro', 'categoria' => 'direito', 'descricao' => 'Isenção para comprar ou manter carro.',
                'etapas' => [$e('Laudo do médico', 30), $e('Pedido na Fazenda', 15), $e('Análise', 60), $e('Resposta')],
                'documentos' => ['documento_identidade', 'comprovante_residencia', 'laudo'], 'modelo_url' => '/uniafibro/modelos/checklist-ipva-icms.pdf'],
            'direito_cnh' => ['nome' => 'CNH especial e carro adaptado', 'categoria' => 'direito', 'descricao' => 'Habilitação com adaptação e carro automático.',
                'etapas' => [$e('Relatório do médico', 30), $e('Perícia no Detran', 30), $e('Exame prático', 30), $e('CNH emitida')],
                'documentos' => ['documento_identidade', 'laudo'], 'modelo_url' => '/uniafibro/modelos/relatorio-medico-cnh-adaptada.pdf'],
            'direito_inss' => ['nome' => 'Benefício no INSS', 'categoria' => 'direito', 'descricao' => 'Auxílio, aposentadoria ou BPC com perícia.',
                'etapas' => [$e('Agendar no Meu INSS', 15), $e('Perícia', 45), $e('Resultado', 30), $e('Recurso, se negado', 30)],
                'documentos' => ['documento_identidade', 'comprovante_residencia', 'laudo', 'exame'], 'modelo_url' => '/uniafibro/guias/pericia-inss.pdf'],
            'direito_passe_livre' => ['nome' => 'Passe livre no transporte', 'categoria' => 'direito', 'descricao' => 'Gratuidade no transporte municipal ou intermunicipal.',
                'etapas' => [$e('Avaliação', 30), $e('Pedido', 15), $e('Cartão emitido')],
                'documentos' => ['documento_identidade', 'comprovante_residencia', 'laudo'], 'modelo_url' => '/uniafibro/modelos/pedido-avaliacao-biopsicossocial.pdf'],
            'direito_cota' => ['nome' => 'Cota para pessoa com deficiência', 'categoria' => 'direito', 'descricao' => 'Vaga de emprego ou concurso pela cota.',
                'etapas' => [$e('Laudo do médico', 30), $e('Avaliação biopsicossocial', 30), $e('Inscrição na vaga')],
                'documentos' => ['documento_identidade', 'laudo'], 'modelo_url' => '/uniafibro/modelos/pedido-avaliacao-biopsicossocial.pdf'],
        ];
    }

    /** Cria os modelos prontos que faltam na empresa. Idempotente. Devolve quantos criou. */
    public function instalarProntos(int $biz, ?int $autor, ?string $categoria = null): int
    {
        $criados = 0;
        foreach (self::modelosProntos() as $chave => $m) {
            if ($categoria !== null && $m['categoria'] !== $categoria) {
                continue;
            }
            $existe = ProcessoModelo::withoutGlobalScopes() // SUPERADMIN: empresa explícita.
                ->where('business_id', $biz)->where('chave', $chave)->exists();
            if ($existe) {
                continue;
            }
            $modelo = new ProcessoModelo;
            $modelo->forceFill(['business_id' => $biz, 'chave' => $chave, 'ativo' => true, 'created_by' => $autor] + $m)->save();
            $criados++;
        }

        return $criados;
    }

    /**
     * Processo novo por cadastro.
     *
     * @param array{nome: string, categoria: string, descricao?: ?string, etapas: list<array{nome: string, prazo_dias?: int|null}>, documentos?: list<string>|null, modelo_url?: ?string} $dados
     */
    public function criarModelo(int $biz, array $dados, ?int $autor): ProcessoModelo
    {
        $etapas = array_values(array_map(static fn (array $e) => [
            'nome' => trim((string) $e['nome']),
            'prazo_dias' => isset($e['prazo_dias']) && $e['prazo_dias'] !== '' ? (int) $e['prazo_dias'] : null,
        ], array_filter($dados['etapas'], static fn ($e) => trim((string) ($e['nome'] ?? '')) !== '')));
        if ($etapas === []) {
            throw new InvalidArgumentException('Informe ao menos uma etapa.');
        }
        $modelo = new ProcessoModelo;
        $modelo->forceFill([
            'business_id' => $biz,
            'chave' => null,
            'nome' => trim($dados['nome']),
            'categoria' => $dados['categoria'],
            'descricao' => isset($dados['descricao']) ? (trim((string) $dados['descricao']) ?: null) : null,
            'etapas' => $etapas,
            'documentos' => array_values(array_unique($dados['documentos'] ?? [])),
            'modelo_url' => isset($dados['modelo_url']) ? (trim((string) $dados['modelo_url']) ?: null) : null,
            'ativo' => true,
            'created_by' => $autor,
        ])->save();

        return $modelo;
    }

    /** @param array{titulo?: ?string, responsavel_id?: ?int, prazo?: ?string} $dados */
    public function abrir(ProcessoModelo $modelo, Associacao $associacao, ?Associada $associada, array $dados, ?int $autor): Processo
    {
        $biz = (int) $associacao->business_id;
        if ((int) $modelo->business_id !== $biz || ($associada !== null && (int) $associada->business_id !== $biz)) {
            throw new InvalidArgumentException('Modelo, associação e associada precisam ser da mesma empresa.');
        }

        return DB::transaction(function () use ($modelo, $associacao, $associada, $dados, $autor, $biz) {
            $p = new Processo;
            $p->forceFill([
                'business_id' => $biz,
                'modelo_id' => (int) $modelo->id,
                'associacao_id' => (int) $associacao->id,
                'associada_id' => $associada?->id,
                'titulo' => trim((string) ($dados['titulo'] ?? '')) ?: $modelo->nome,
                'responsavel_id' => $dados['responsavel_id'] ?? null,
                'prazo' => $dados['prazo'] ?? null,
                'etapa' => 0,
                'etapa_desde' => now()->toDateString(),
                'situacao' => 'aberto',
                'created_by' => $autor,
            ])->save();
            $this->evento($p, 'aberto', 0, null, $autor);

            return $p;
        });
    }

    /** Conclui a etapa atual: passa para a próxima ou conclui o processo. */
    public function avancar(Processo $p, ?string $nota, ?int $autor): Processo
    {
        if ($p->situacao !== 'aberto') {
            throw new InvalidArgumentException('Este processo já foi concluído.');
        }
        $etapas = $this->etapas($p);

        return DB::transaction(function () use ($p, $nota, $autor, $etapas) {
            $this->evento($p, 'etapa', (int) $p->etapa, $nota, $autor);
            if ((int) $p->etapa >= count($etapas) - 1) {
                $p->forceFill(['situacao' => 'concluido', 'concluido_em' => now()])->save();
                $this->evento($p, 'concluido', (int) $p->etapa, null, $autor);
            } else {
                $p->forceFill(['etapa' => (int) $p->etapa + 1, 'etapa_desde' => now()->toDateString()])->save();
            }

            return $p;
        });
    }

    public function anotar(Processo $p, string $texto, ?int $autor): void
    {
        $this->evento($p, 'nota', (int) $p->etapa, trim($texto), $autor);
    }

    /**
     * Etapas atrasadas dos processos abertos da empresa (US-ASSOC-008): aviso, nunca trava.
     *
     * @param  list<int>|null  $associacaoIds  alcance do usuário; null = a empresa inteira
     * @return list<array<string, mixed>>
     */
    public function atrasados(int $biz, ?array $associacaoIds = null, ?CarbonImmutable $hoje = null): array
    {
        if (! Schema::hasTable('assoc_processos') || $associacaoIds === []) {
            return [];
        }
        $hoje = ($hoje ?? CarbonImmutable::today())->startOfDay();
        $saida = [];
        $abertos = Processo::withoutGlobalScopes() // SUPERADMIN: empresa explícita (o Início pode vir de defer).
            ->where('business_id', $biz)->where('situacao', 'aberto')
            ->when($associacaoIds !== null, fn ($q) => $q->whereIn('associacao_id', $associacaoIds))
            ->with(['modelo' => fn ($q) => $q->withoutGlobalScopes()->where('business_id', $biz)])
            ->orderBy('etapa_desde')->get();
        foreach ($abertos as $p) {
            $atraso = $this->atraso($p, $hoje);
            if ($atraso === null) {
                continue;
            }
            $saida[] = [
                'id' => (int) $p->id,
                'titulo' => (string) $p->titulo,
                'etapa' => $this->etapas($p)[(int) $p->etapa]['nome'] ?? '',
                'dias' => $atraso,
                'href' => "/associacoes/processos?ver={$p->id}",
            ];
        }

        return $saida;
    }

    /** Dias de atraso da etapa atual (ou do prazo do processo); null se em dia. */
    public function atraso(Processo $p, ?CarbonImmutable $hoje = null): ?int
    {
        $hoje = ($hoje ?? CarbonImmutable::today())->startOfDay();
        if ($p->situacao !== 'aberto') {
            return null;
        }
        $dias = [];
        $prazoEtapa = $this->etapas($p)[(int) $p->etapa]['prazo_dias'] ?? null;
        if ($prazoEtapa !== null) {
            $limite = CarbonImmutable::parse($p->etapa_desde->toDateString())->addDays((int) $prazoEtapa);
            if ($limite->lt($hoje)) {
                $dias[] = (int) $limite->diffInDays($hoje);
            }
        }
        if ($p->prazo !== null && CarbonImmutable::parse($p->prazo->toDateString())->lt($hoje)) {
            $dias[] = (int) CarbonImmutable::parse($p->prazo->toDateString())->diffInDays($hoje);
        }

        return $dias === [] ? null : max($dias);
    }

    /** Tudo o que a tela mostra de uma instância: etapas, checklist e linha do tempo. @return array<string, mixed> */
    public function paraTela(Processo $p): array
    {
        $biz = (int) $p->business_id;
        $modelo = $p->relationLoaded('modelo') ? $p->modelo : ProcessoModelo::withoutGlobalScopes()->where('business_id', $biz)->find($p->modelo_id); // SUPERADMIN: empresa explícita.
        $tipos = CatalogoDeDocumentos::tipos();
        $exigidos = is_array($modelo?->documentos) ? $modelo->documentos : [];
        $temDoc = $exigidos === [] ? [] : DB::table('assoc_documentos')
            ->where('business_id', $biz)->where('associacao_id', (int) $p->associacao_id)
            ->whereNull('removido_em')->whereIn('tipo', $exigidos)
            ->when(Schema::hasColumn('assoc_documentos', 'situacao'), fn ($q) => $q->whereNull('substituido_em')->where('situacao', '!=', 'recusado')
                ->when($p->associada_id !== null, fn ($qq) => $qq->where('associada_id', (int) $p->associada_id), fn ($qq) => $qq->whereNull('associada_id')))
            ->pluck('tipo')->flip()->all();
        $eventos = ProcessoEvento::withoutGlobalScopes() // SUPERADMIN: empresa explícita.
            ->where('business_id', $biz)->where('processo_id', (int) $p->id)->orderBy('em')->orderBy('id')->get();
        $ids = array_values(array_filter(array_unique(array_merge([(int) $p->responsavel_id], $eventos->pluck('user_id')->map(fn ($v) => (int) $v)->all()))));
        $nomes = $ids === [] ? [] : DB::table('users')->where('business_id', $biz)->whereIn('id', $ids)->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [(int) $u->id => trim(((string) $u->first_name).' '.((string) $u->last_name))])->all();

        return [
            'id' => (int) $p->id,
            'titulo' => (string) $p->titulo,
            'modelo' => (string) ($modelo?->nome ?? ''),
            'modelo_url' => $modelo?->modelo_url,
            'associada_id' => $p->associada_id !== null ? (int) $p->associada_id : null,
            'situacao' => (string) $p->situacao,
            'responsavel' => $p->responsavel_id !== null ? ($nomes[$p->responsavel_id] ?? null) : null,
            'prazo' => $p->prazo?->toDateString(),
            'etapa' => (int) $p->etapa,
            'etapas' => array_map(static fn (array $e, int $i) => $e + ['n' => $i], $this->etapas($p), array_keys($this->etapas($p))),
            'atraso' => $this->atraso($p),
            'checklist' => array_map(static fn (string $t) => [
                'tipo' => $t,
                'nome' => $tipos[$t]['nome'] ?? $t,
                // Laudo e exame ficam no app de saúde da pessoa: aqui só dizemos onde está.
                'estado' => CatalogoDeDocumentos::sensivel($t) ? 'no_nucleo' : (isset($temDoc[$t]) ? 'tem' : 'falta'),
            ], $exigidos),
            'linha_do_tempo' => $eventos
                ->map(fn (ProcessoEvento $ev) => [
                    'tipo' => $ev->tipo, 'etapa' => $ev->etapa, 'texto' => $ev->texto,
                    'quem' => $ev->user_id !== null ? ($nomes[$ev->user_id] ?? null) : null,
                    'em' => $ev->em->format('Y-m-d H:i'),
                ])->values()->all(),
        ];
    }

    /** @return list<array{nome: string, prazo_dias: int|null}> */
    private function etapas(Processo $p): array
    {
        $modelo = $p->relationLoaded('modelo') ? $p->modelo
            : ProcessoModelo::withoutGlobalScopes()->where('business_id', (int) $p->business_id)->find($p->modelo_id); // SUPERADMIN: empresa explícita.

        return is_array($modelo?->etapas) ? array_values($modelo->etapas) : [];
    }

    private function evento(Processo $p, string $tipo, ?int $etapa, ?string $texto, ?int $autor): void
    {
        $ev = new ProcessoEvento;
        $ev->forceFill([
            'business_id' => (int) $p->business_id, 'processo_id' => (int) $p->id, 'tipo' => $tipo,
            'etapa' => $etapa, 'texto' => $texto !== null && trim($texto) !== '' ? mb_substr(trim($texto), 0, 500) : null,
            'user_id' => $autor, 'em' => now(),
        ])->save();
    }
}

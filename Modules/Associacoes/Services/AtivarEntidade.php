<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * "Ativar como cliente" (ADR 0477 D5 · canvas PlatEntidadeAtivar).
 *
 * Transforma uma entidade mapeada em cliente: (1) acha ou cria a ficha dela na empresa da plataforma
 * (`assoc_associacoes`), já preenchida com nome, CNPJ, cidade, UF, abertura, diretoria conhecida e,
 * nas notas internas, o que a plataforma sabe (contatos, próximo passo, oportunidades e documentos);
 * (2) cria a empresa da associação pelo caminho único {@see EmpresaDaAssociacao::criar} (ADR 0464),
 * que assina o pacote Associações e grava o vínculo; (3) marca a entidade como cliente.
 *
 * Idempotente: entidade já ativada não cria nada; ficha já criada numa tentativa anterior é
 * reaproveitada; ficha que já tem empresa só marca a entidade. A pesquisa de nível fica na
 * plataforma — só vai para a associação se o administrador marcar "compartilhar o diagnóstico".
 */
class AtivarEntidade
{
    public function __construct(
        private readonly EntidadesDaPlataforma $entidades,
        private readonly EmpresaDaAssociacao $empresas,
    ) {}

    /**
     * @param  array{nome: string, email: string, usuario?: ?string, plano?: ?string, compartilhar_diagnostico?: bool}  $dados
     * @return array{empresa: int, associacao_id: int, novo: bool, usuario: ?string}
     */
    public function ativar(int $biz, int $id, array $dados, int $autor, string $autorNome): array
    {
        $m = $this->entidades->exigir($biz, $id);
        $ficha = EntidadesDaPlataforma::json($m->interno ?? null);
        if (! empty($m->ativada_em)) {
            return ['empresa' => (int) ($ficha['cliente']['empresa'] ?? 0), 'associacao_id' => (int) $m->associacao_id, 'novo' => false, 'usuario' => null];
        }

        $associacaoId = $this->fichaNaPlataforma($biz, $m, $ficha, $dados);
        $empresa = (int) (DB::table('assoc_associacoes')->where('business_id', $biz)->where('id', $associacaoId)->value('empresa_id') ?? 0);
        $usuario = null;
        $novo = false;
        if ($empresa === 0) {
            $usuario = $this->usuarioLivre((string) ($dados['usuario'] ?? '') ?: Str::before($dados['email'], '@'));
            $empresa = $this->empresas->criar($biz, $associacaoId, [
                'nome' => $dados['nome'],
                'email' => $dados['email'],
                'usuario' => $usuario,
                // Senha aleatória que ninguém conhece: a presidente cria a dela pelo "Esqueci minha senha".
                'senha' => Str::password(24),
            ], $autor);
            $novo = true;
        }

        $this->completarFichaPropria($empresa, $m, $dados);

        $this->entidades->mudarInterno($biz, $id, function (array $f) use ($empresa, $dados, $autorNome) {
            $f['cliente'] = [
                'empresa' => $empresa,
                'compartilhar_diagnostico' => (bool) ($dados['compartilhar_diagnostico'] ?? false),
                'por' => $autorNome,
                'em' => now()->toIso8601String(),
            ];

            return $f;
        });
        DB::table('assoc_mapa')->where('business_id', $biz)->where('id', $id)->update(['ativada_em' => now(), 'updated_at' => now()]);

        return ['empresa' => $empresa, 'associacao_id' => $associacaoId, 'novo' => $novo, 'usuario' => $usuario];
    }

    /** O que vai para a empresa nova (lista do canvas), calculado a partir da ficha. @return list<array{t: string, d: string}> */
    public static function oQueVai(array $entidade): array
    {
        $docs = count((array) ($entidade['documentos'] ?? []));
        $hist = count((array) ($entidade['historico'] ?? []));

        return [
            ['t' => 'Nome, CNPJ, cidade e data de abertura', 'd' => 'Dados'],
            ['t' => $entidade['lider'] ? 'Diretoria conhecida ('.$entidade['lider'].')' : 'Diretoria (ainda sem nome conhecido)', 'd' => 'Documentos e diretoria'],
            ['t' => $docs === 0 ? 'Nenhum documento anexado' : $docs.' documento'.($docs === 1 ? '' : 's').' anexado'.($docs === 1 ? '' : 's').' (links)', 'd' => 'Notas da ficha'],
            ['t' => 'Plano escolhido abaixo', 'd' => 'Assinatura'],
            ['t' => 'Diagnóstico da pesquisa de nível', 'd' => 'só se compartilhar'],
            ['t' => $hist === 0 ? 'Histórico de contatos (vazio)' : 'Histórico de contatos ('.$hist.')', 'd' => 'fica na plataforma'],
        ];
    }

    /** @param array<string, mixed> $ficha @param array<string, mixed> $dados */
    private function fichaNaPlataforma(int $biz, object $m, array $ficha, array $dados): int
    {
        $existente = null;
        if (! empty($m->associacao_id)) {
            $existente = DB::table('assoc_associacoes')->where('business_id', $biz)->where('id', (int) $m->associacao_id)->value('id');
        }
        $digitos = (string) preg_replace('/\D/', '', (string) $m->cnpj);
        if ($existente === null && strlen($digitos) === 14) {
            $existente = DB::table('assoc_associacoes')->where('business_id', $biz)->whereNotNull('cnpj')->get(['id', 'cnpj'])
                ->first(fn ($a) => preg_replace('/\D/', '', (string) $a->cnpj) === $digitos)?->id;
        }
        if ($existente === null) {
            $existente = DB::table('assoc_associacoes')->where('business_id', $biz)->where('nome', $m->nome)->value('id');
        }

        $plano = in_array($dados['plano'] ?? null, ['associacao', 'premium'], true) ? $dados['plano'] : 'associacao';
        $notas = $this->notas($m, $ficha);
        if ($existente !== null) {
            $id = (int) $existente;
            $atual = (string) (DB::table('assoc_associacoes')->where('id', $id)->value('notas_internas') ?? '');
            $campos = ['updated_at' => now()];
            if (! str_contains($atual, 'Vinda das Entidades da plataforma')) {
                $campos['notas_internas'] = trim($atual."\n\n".$notas);
            }
            if (DB::table('assoc_associacoes')->where('id', $id)->whereNull('empresa_id')->exists()) {
                $campos['plano'] = $plano;
            }
            DB::table('assoc_associacoes')->where('business_id', $biz)->where('id', $id)->update($campos);
        } else {
            $abertura = AlcanceMrosc::abertura($m->abertura);
            $linha = [
                'business_id' => $biz,
                'nome' => Str::limit((string) $m->nome, 191, ''),
                'sigla' => $m->sigla ? Str::limit((string) $m->sigla, 30, '') : null,
                'cidade' => Str::limit((string) ($m->cidade ?: '—'), 120, ''),
                'regiao' => $m->regiao,
                'cnpj' => $m->cnpj,
                'situacao' => 'ativa',
                'created_at' => now(),
                'updated_at' => now(),
            ];
            foreach ([
                'uf' => $m->uf,
                'fundada_em' => $abertura && ! $abertura['aproximada'] ? $abertura['data']->format('Y-m-d') : null,
                'plano' => $plano,
                'notas_internas' => $notas,
                'diretoria' => $this->diretoria($m),
            ] as $coluna => $valor) {
                if (Schema::hasColumn('assoc_associacoes', $coluna)) {
                    $linha[$coluna] = $valor;
                }
            }
            $id = (int) DB::table('assoc_associacoes')->insertGetId($linha);
        }
        DB::table('assoc_mapa')->where('business_id', $biz)->where('id', (int) $m->id)->update(['associacao_id' => $id, 'updated_at' => now()]);

        return $id;
    }

    /** Diretoria e diagnóstico (se compartilhado) na ficha própria da empresa nova. @param array<string, mixed> $dados */
    private function completarFichaPropria(int $empresa, object $m, array $dados): void
    {
        if ($empresa <= 0) {
            return;
        }
        $propria = DB::table('assoc_associacoes')->where('business_id', $empresa)->orderBy('id')->first();
        if ($propria === null) {
            return;
        }
        $campos = [];
        if (Schema::hasColumn('assoc_associacoes', 'diretoria') && empty($propria->diretoria) && ($d = $this->diretoria($m)) !== null) {
            $campos['diretoria'] = $d;
        }
        if (! empty($dados['compartilhar_diagnostico']) && Schema::hasColumn('assoc_associacoes', 'notas_internas')) {
            $pesquisa = (array) (EntidadesDaPlataforma::json($m->interno ?? null)['pesquisa'] ?? []);
            if ($pesquisa !== [] && ! str_contains((string) $propria->notas_internas, 'Diagnóstico da plataforma')) {
                $campos['notas_internas'] = trim(((string) $propria->notas_internas)."\n\n".self::diagnostico($pesquisa));
            }
        }
        if ($campos !== []) {
            DB::table('assoc_associacoes')->where('business_id', $empresa)->where('id', $propria->id)->update($campos + ['updated_at' => now()]);
        }
    }

    /** @param array<string, mixed> $pesquisa */
    public static function diagnostico(array $pesquisa): string
    {
        $r = PesquisaDeNivel::avaliar((array) ($pesquisa['itens'] ?? []));
        $linhas = ["Diagnóstico da plataforma (pesquisa de ".self::dataBR((string) ($pesquisa['data'] ?? '')).'): nível '.$r['nivel'].', '.$r['feitos_nivel1'].' de '.$r['total_nivel1'].' itens do nível 1.'];
        if ($r['proximo'] !== null) {
            $faltam = array_map(fn ($i) => $i['rotulo'], array_filter($r['niveis'][$r['proximo'] - 1]['itens'], fn ($i) => ! $i['ok']));
            $linhas[] = 'Falta para o nível '.$r['proximo'].': '.implode(', ', $faltam).'.';
        }

        return implode("\n", $linhas);
    }

    /** @param array<string, mixed> $int o `interno` da entidade */
    private function notas(object $m, array $int): string
    {
        $l = ['Vinda das Entidades da plataforma em '.now()->format('d/m/Y').'.'];
        if (($lider = PrioridadeDaEntidade::texto($int['lider'] ?? null)) !== null) {
            $l[] = 'Liderança: '.$lider.'.';
        }
        if (is_string($int['proxPasso'] ?? null) && $int['proxPasso'] !== '') {
            $l[] = 'Próximo passo: '.$int['proxPasso'];
        }
        foreach (EntidadesDaPlataforma::lista($int['oportunidades'] ?? [], 'titulo') as $o) {
            $l[] = 'Oportunidade: '.($o['titulo'] ?? '').(! empty($o['detalhe']) ? ' — '.$o['detalhe'] : '')
                .(! empty($o['situacao']) ? ' ('.(EntidadesDaPlataforma::SITUACOES_OPORTUNIDADE[$o['situacao']] ?? $o['situacao']).')' : '');
        }
        foreach (EntidadesDaPlataforma::lista($int['documentos'] ?? [], 'nome') as $d) {
            $l[] = 'Documento: '.($d['nome'] ?? '').(! empty($d['url']) ? ' — '.$d['url'] : '');
        }
        foreach (EntidadesDaPlataforma::lista($int['contatos'] ?? [], 'texto') as $h) {
            $l[] = 'Contato '.self::dataBR((string) ($h['data'] ?? '')).' · '.(EntidadesDaPlataforma::CANAIS[$h['canal'] ?? ''] ?? ($h['canal'] ?? '')).' · '
                .(EntidadesDaPlataforma::RESULTADOS[$h['resultado'] ?? ''] ?? '').(! empty($h['texto']) ? ': '.$h['texto'] : '');
        }

        return implode("\n", $l);
    }

    private function diretoria(object $m): ?string
    {
        $lider = PrioridadeDaEntidade::texto(EntidadesDaPlataforma::json($m->interno ?? null)['lider'] ?? null);
        if (! PrioridadeDaEntidade::liderancaIdentificada($lider)) {
            return null;
        }
        $nome = trim((string) preg_replace('/\s*\((presidente|presidenta)\)\s*$/iu', '', (string) $lider));

        return json_encode([['cargo' => 'Presidente', 'nome' => $nome]], JSON_UNESCAPED_UNICODE);
    }

    private function usuarioLivre(string $base): string
    {
        $base = Str::limit((string) preg_replace('/[^a-z0-9_-]/', '', Str::lower(Str::ascii($base))), 50, '') ?: 'associacao';
        if (strlen($base) < 4) {
            $base = str_pad($base, 4, '0');
        }
        $u = $base;
        while (DB::table('users')->where('username', $u)->exists()) {
            $u = $base.'_'.Str::lower(Str::random(4));
        }

        return $u;
    }

    private static function dataBR(string $iso): string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($iso, 0, 10));

        return $d ? $d->format('d/m/Y') : '—';
    }
}

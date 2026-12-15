<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Ai;

use App\Services\FeatureFlagService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Jana\Http\Controllers\TelaUnicaController;
use Modules\Jana\Services\Modulos\FichasAoLado;

/**
 * Os registros de que a Jana fala numa resposta, para a conversa oferecer "abrir ao lado"
 * (RUNBOOK-tela-unica, etapa 4 · UC-JUNICA-29).
 *
 * De onde vêm: SÓ do RESULTADO das ferramentas chamadas no turno, nunca do texto da IA. O texto é
 * livre (o modelo pode errar ou inventar um número); o resultado da ferramenta é a consulta da
 * própria empresa, com `business_id` da conversa. Mesmo padrão dos `cartoes`
 * ({@see \Modules\Jana\Ai\Tools\Motor\MotorPerguntarChatTool::cartoesDoResultado}).
 *
 * Duas etapas:
 *  1. {@see self::doResultado()}: lê o JSON de uma ferramenta e tira os candidatos `{tipo, id}`.
 *     Barato, sem banco; o driver acumula durante o stream.
 *  2. {@see self::conferir()}: no fim do turno, abre cada candidato pela MESMA porta do painel
 *     ({@see FichasAoLado}, com a permissão do módulo dono). Tipo que nenhum módulo mostra, id que
 *     não existe, de outra empresa ou que a pessoa não pode ver: fica de fora. O rótulo do botão é
 *     o título da ficha, escrito pelo módulo dono.
 *
 * Clicar no botão ainda passa por `/ia/unica/ficha/{tipo}/{id}`, que confere tudo de novo.
 */
final class RegistrosCitados
{
    /** Chave por empresa no GrowthBook. Sem ela, a resposta não leva `ligadas`. */
    public const CHAVE = 'useJanaTelasAoLadoNaConversa';

    /** Botões por resposta, no máximo; também limita quantas fichas são conferidas. */
    public const MAXIMO = 8;

    /** Produtos devolvidos pela ferramenta fiscal: acima disto é uma lista, não "o produto de que falou". */
    private const PRODUTOS_CITADOS = 3;

    public function __construct(private readonly FichasAoLado $fichas) {}

    /** Ligada para a empresa: esta chave e a da tela única (sem ela a ficha não abre). */
    public static function ligada(int $businessId): bool
    {
        return $businessId > 0
            && TelaUnicaController::ligada($businessId)
            && app(FeatureFlagService::class)->isOn(self::CHAVE, ['business_id' => $businessId]);
    }

    /**
     * Candidatos citados no resultado de UMA ferramenta. Não confere nada: só lê o formato.
     *
     * Toda ferramenta pode declarar o que citou numa chave `registros`: `[{tipo, id}]` (é o
     * caminho para ferramentas novas). As de antes da convenção são lidas pelo formato delas.
     * Uma chave `abrir`: `{tipo, id}` é o registro que a pessoa pediu para ver, e a tela abre sozinha.
     *
     * @return list<array{tipo: string, id: int, abrir?: true}>
     */
    public static function doResultado(string $ferramenta, mixed $resultado): array
    {
        if (! is_string($resultado)) {
            return [];
        }
        $r = json_decode($resultado, true);
        if (! is_array($r)) {
            return [];
        }

        $achados = [];
        $por = function (string $tipo, mixed $id) use (&$achados): void {
            if (is_int($id) && $id > 0) {
                $achados[] = ['tipo' => $tipo, 'id' => $id];
            }
        };
        $linhas = fn (mixed $v): array => is_array($v) ? array_values(array_filter($v, 'is_array')) : [];

        // `abrir`: a pessoa pediu este registro e ele é um só (UC-JUNICA-31); a tela abre sozinha.
        $abrir = $r['abrir'] ?? null;
        if (is_array($abrir) && is_string($abrir['tipo'] ?? null) && preg_match('/^[a-z][a-z_]{0,39}$/', $abrir['tipo']) === 1
            && is_int($abrir['id'] ?? null) && $abrir['id'] > 0) {
            $achados[] = ['tipo' => $abrir['tipo'], 'id' => $abrir['id'], 'abrir' => true];
        }

        foreach ($linhas($r['registros'] ?? null) as $reg) {
            if (is_string($reg['tipo'] ?? null) && preg_match('/^[a-z][a-z_]{0,39}$/', $reg['tipo']) === 1) {
                $por($reg['tipo'], $reg['id'] ?? null);
            }
        }

        switch ($ferramenta) {
            case 'InadimplenciaTool':
                foreach ($linhas($r['top_5_devedores'] ?? null) as $l) {
                    $por('cliente', $l['id'] ?? null);
                }
                break;
            case 'OportunidadesTool':
                foreach ([...$linhas($r['combo_candidatos'] ?? null), ...$linhas($r['reativacao_candidatos'] ?? null)] as $l) {
                    $por('cliente', $l['contact_id'] ?? null);
                    $por('produto', $l['product_id'] ?? null);
                }
                break;
            case 'ProdutoFiscalTool':
                $produtos = array_is_list($r) ? $linhas($r) : [];
                if (count($produtos) <= self::PRODUTOS_CITADOS) {
                    foreach ($produtos as $l) {
                        $por('produto', $l['id'] ?? null);
                    }
                }
                break;
        }

        return $achados;
    }

    /**
     * Os candidatos que esta pessoa abre agora, na forma de `RegistroLigado` da tela.
     *
     * @param  list<array<string, mixed>>  $candidatos  vêm da IA ou da ferramenta: conferidos aqui
     * @return list<array{tipo: string, id: int, rotulo: string, valor: null, destaque: null, abrir?: true}>
     */
    public function conferir(Authorizable $usuario, int $businessId, array $candidatos): array
    {
        $vistos = [];
        $ligadas = [];
        // O pedido para abrir vem antes: o mesmo registro citado por outra ferramenta não o apaga.
        usort($candidatos, fn ($a, $b) => (($b['abrir'] ?? false) === true) <=> (($a['abrir'] ?? false) === true));
        foreach ($candidatos as $c) {
            $tipo = (string) ($c['tipo'] ?? '');
            $id = (int) ($c['id'] ?? 0);
            $chave = "{$tipo}:{$id}";
            if ($id <= 0 || $tipo === '' || isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;
            if (count($vistos) > self::MAXIMO) {
                break;
            }
            $ficha = $this->fichas->abrir($usuario, $businessId, $tipo, $id);
            if ($ficha !== null) {
                $ligadas[] = ['tipo' => $tipo, 'id' => $id, 'rotulo' => $ficha->titulo, 'valor' => null, 'destaque' => null]
                    + (($c['abrir'] ?? false) === true ? ['abrir' => true] : []);
            }
        }

        return $ligadas;
    }
}

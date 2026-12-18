<?php

declare(strict_types=1);

namespace Modules\Producao\Services\Jana;

use App\Contracts\Jana\PreencheAoLado;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;
use Modules\Producao\Entities\Ordem;
use Modules\Producao\Entities\Programacao;
use Modules\Producao\Services\MateriaisDaEtapa;

/**
 * A Jana preenche o material gasto numa OP ("usei 3 m² de lona na OP 12"), e a pessoa baixa no Apontamento
 * (UC-JUNICA-36: valor e estoque · UC-PCMAT). A baixa é a de sempre, `POST /producao/apontamento/material`: ela
 * tira do estoque do local da venda pelo custo do lote, e é o servidor que confere estoque, rolo e situação da OS.
 *
 * A MESMA regra da tela do operador: só quem tem a etapa iniciada nesta OP aponta material nela
 * ({@see \Modules\Producao\Services\ConsumoMaterialService::registrar}), e só os materiais que a tela oferece
 * para a etapa ({@see MateriaisDaEtapa}: receita e já apontados). A Jana passa o nome e a quantidade; nenhum custo
 * entra. O rascunho guarda `para` = "{variation_id}:{quantidade}". Não grava nada: devolve a proposta.
 */
final class MaterialDaOpAoLado implements PreencheAoLado
{
    public function __construct(private readonly ModuleUtil $modulos) {}

    public function tipo(): string
    {
        return 'op';
    }

    public function campos(): string
    {
        return 'material (o nome de um material da OP, como "lona") e quantidade (na unidade do material, como "3" ou "2,5")';
    }

    /** "OP 12", "OS 12" ou "12": o número da OP é o id dela, na empresa pedida. */
    public function achar(int $businessId, string $referencia): ?int
    {
        $resto = trim(preg_replace(OrdemEncontradaAoLado::PREFIXO, '', trim($referencia)) ?? '');
        if ($businessId <= 0 || preg_match('/^\d{1,10}$/', $resto) !== 1) {
            return null;
        }

        return DB::table('pcp_ordens')->where('business_id', $businessId)->where('id', (int) $resto)->exists() ? (int) $resto : null;
    }

    public function propor(Authorizable $usuario, int $businessId, int $id, array $pedido): array
    {
        $pacote = $usuario->can('superadmin') || $this->modulos->hasThePermissionInSubscription($businessId, 'producao_module');
        if ($businessId <= 0 || $id <= 0 || ! $pacote || ! $usuario->can('producao.access')) {
            return ['ok' => false, 'erro' => 'Não encontrei essa OP para você apontar material.'];
        }
        $etapa = Programacao::query()->where('business_id', $businessId)->where('os_tipo', Ordem::OS_TIPO)->where('os_id', $id)
            ->where('user_id', ($usuario instanceof User ? (int) $usuario->id : 0))->where('status', 'iniciada')->orderBy('id')->first(['id']);
        if ($etapa === null) {
            return ['ok' => false, 'erro' => "Você não tem etapa iniciada na OP {$id}: o material é apontado por quem faz a etapa, depois de iniciar."];
        }

        $quantidade = str_replace(',', '.', trim((string) ($pedido['quantidade'] ?? '')));
        if (! is_numeric($quantidade) || (float) $quantidade <= 0) {
            return ['ok' => false, 'erro' => 'Diga quanto material foi gasto.'];
        }
        $falado = trim((string) ($pedido['material'] ?? ''));
        $materiais = app(MateriaisDaEtapa::class)->paraEtapas($businessId, [(int) $etapa->id])[(int) $etapa->id] ?? [];
        $achados = array_values(array_filter($materiais, fn (array $m) => $falado !== '' && mb_stripos($m['nome'], $falado) !== false));
        $iguais = array_values(array_filter($achados, fn (array $m) => mb_strtolower(trim($m['nome'])) === mb_strtolower($falado)));
        $achados = count($iguais) === 1 ? $iguais : $achados;
        if (count($achados) !== 1) {
            return ['ok' => false, 'erro' => $achados === []
                ? "A OP {$id} não tem material com \"{$falado}\". Os da OP: ".(implode(', ', array_column($materiais, 'nome')) ?: 'nenhum').'.'
                : "Achei mais de um material com \"{$falado}\" na OP {$id}: ".implode(', ', array_column($achados, 'nome')).'. Qual deles?'];
        }
        $m = $achados[0];
        $q = rtrim(rtrim(number_format(round((float) $quantidade, 4), 4, '.', ''), '0'), '.');
        $un = $m['unidade'] !== null && $m['unidade'] !== '' ? ' '.$m['unidade'] : '';
        $br = fn (string $n) => str_replace('.', ',', rtrim(rtrim($n, '0'), '.') ?: '0');

        return ['ok' => true, 'campos' => [[
            'campo' => 'material',
            'rotulo' => 'Material',
            'de' => null,
            'para' => $m['variation_id'].':'.$q,
            'de_rotulo' => 'já apontado '.$br($m['apontado']).$un.' de '.$m['nome'],
            'para_rotulo' => 'mais '.$br($q).$un.' de '.$m['nome'],
            // A baixa sai do estoque pelo custo do lote; a tela do operador não estorna material.
            'sem_volta' => 'Depois de baixar, o material sai do estoque e não volta pela tela.',
        ]]];
    }
}

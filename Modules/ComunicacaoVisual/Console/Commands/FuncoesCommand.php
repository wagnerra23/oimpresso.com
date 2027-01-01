<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/**
 * comunicacao-visual:funcoes — mostra, liga e desliga as funções da gráfica por empresa (US-COMVIS-024).
 *
 * Mesmo caminho da tela Materiais (`RecursosDaGrafica::definir`), para ligar em grupos pequenos logo depois de
 * publicar. Sem `--ligar` nem `--desligar`, só lê. A saída traz id da empresa e contagens, nunca nome.
 *
 * Função que manda mensagem ao cliente não é ligada por aqui: quem cuida da gráfica liga na tela.
 * Só empresa com o pacote da Comunicação Visual entra. Tier 0 (ADR 0093): toda consulta filtra a empresa recebida.
 *
 *   php artisan comunicacao-visual:funcoes todas --json
 *   php artisan comunicacao-visual:funcoes 98 --ligar=cancelar_os,terceiros
 */
class FuncoesCommand extends Command
{
    protected $signature = 'comunicacao-visual:funcoes
        {empresas : ids separados por vírgula, ou "todas" as que têm o pacote}
        {--ligar= : funções a ligar, separadas por vírgula}
        {--desligar= : funções a desligar, separadas por vírgula}
        {--json : saída em JSON}';

    protected $description = 'Mostra, liga e desliga as funções da gráfica por empresa. Sem --ligar nem --desligar, só lê.';

    public const FALAM_COM_CLIENTE = ['aviso_pronto', 'aviso_instalacao'];

    public function handle(RecursosDaGrafica $recursos): int
    {
        [$ligar, $desligar] = [$this->lista((string) $this->option('ligar')), $this->lista((string) $this->option('desligar'))];
        $estranhas = array_diff([...$ligar, ...$desligar], array_keys(RecursosDaGrafica::CATALOGO));
        if ($estranhas !== [] || array_intersect($ligar, $desligar) !== []) {
            $this->error($estranhas !== [] ? 'Função desconhecida: '.implode(', ', $estranhas).'.' : 'A mesma função está em ligar e em desligar.');

            return self::FAILURE;
        }
        if (array_intersect($ligar, self::FALAM_COM_CLIENTE) !== []) {
            $this->error('Função que manda mensagem ao cliente só se liga na tela Materiais, por quem cuida da gráfica.');

            return self::FAILURE;
        }
        if (array_intersect($ligar, RecursosDaGrafica::SO_ADMINISTRADOR) !== []) {
            $this->error('A venda da OS mexe no financeiro da empresa: só o administrador liga, na tela Materiais.');

            return self::FAILURE;
        }
        $todas = $this->argument('empresas') === 'todas';
        $ids = $todas ? DB::table('business')->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all() : array_map('intval', $this->lista((string) $this->argument('empresas')));
        $comPacote = array_values(array_filter($ids, fn (int $b) => $b > 0 && DB::table('business')->where('id', $b)->exists() && ComunicacaoVisualLiberado::pacoteAtivo($b)));
        if (! $todas && count($comPacote) !== count($ids)) {
            $this->error('Empresa inexistente ou sem o pacote da Comunicação Visual: '.implode(', ', array_diff($ids, $comPacote)).'. Nada foi mudado.');

            return self::FAILURE;
        }

        $linhas = [];
        foreach ($comPacote as $biz) {
            $antes = array_keys(array_filter($recursos->daEmpresa($biz)));
            DB::transaction(function () use ($biz, $ligar, $desligar, $recursos) {
                foreach ($ligar as $r) {
                    $recursos->definir($biz, $r, true, null);
                }
                foreach ($desligar as $r) {
                    $recursos->definir($biz, $r, false, null);
                }
            });
            $linhas[] = ['empresa' => $biz, 'materiais' => $this->conta('comvis_materiais', $biz), 'orcamentos' => $this->conta('comvis_orcamentos', $biz),
                'os_abertas' => DB::table('comvis_os')->where('business_id', $biz)->whereNull('deleted_at')->whereNotIn('status_etapa', ['concluida', 'cancelada'])->count(),
                'antes' => $antes, 'agora' => array_keys(array_filter($recursos->daEmpresa($biz)))];
        }
        if ($this->option('json')) {
            $this->line((string) json_encode(['_meta' => ['schema' => 'comvis-funcoes/v1', 'em' => now()->toIso8601String()], 'empresas' => $linhas], JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }
        $this->table(['Empresa', 'Materiais', 'Orçamentos', 'OS abertas', 'Antes', 'Agora'],
            array_map(fn (array $l) => [$l['empresa'], $l['materiais'], $l['orcamentos'], $l['os_abertas'], implode(', ', $l['antes']), implode(', ', $l['agora'])], $linhas));

        return self::SUCCESS;
    }

    private function conta(string $tabela, int $biz): int
    {
        return DB::table($tabela)->where('business_id', $biz)->whereNull('deleted_at')->count();
    }

    /** @return list<string> */
    private function lista(string $v): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $v)))));
    }
}

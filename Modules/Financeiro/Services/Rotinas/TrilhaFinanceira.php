<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\Trilha;

/** Lê a trilha do período e diz se ela está inteira (US-FIN-101). */
final class TrilhaFinanceira extends Consulta
{
    private const FEITO = ['Baixa criada' => 'Recebimento ou pagamento gravado', 'Baixa mudada' => 'Recebimento ou pagamento mudado', 'Baixa apagada' => 'Recebimento ou pagamento apagado'];

    private const CAMPOS = ['tipo' => 'Tipo', 'status' => 'Situação', 'plano_conta_id' => 'Classificação', 'competencia_mes' => 'Mês', 'cliente_descricao' => 'Pessoa',
        'valor_total' => 'Valor', 'valor_aberto' => 'Em aberto', 'vencimento' => 'Vencimento', 'aprovacao_status' => 'Aprovação', 'valor_baixa' => 'Valor', 'juros' => 'Juros', 'multa' => 'Multa',
        'desconto' => 'Desconto', 'data_baixa' => 'Data', 'meio_pagamento' => 'Forma', 'observacoes' => 'Observação', 'rotina' => 'Rotina', 'feito' => 'Feito'];

    private const PALAVRAS = ['receber' => 'a receber', 'pagar' => 'a pagar', 'aberto' => 'em aberto', 'parcial' => 'pago em parte', 'quitado' => 'quitada', 'cancelado' => 'cancelada',
        'pendente' => 'esperando', 'aprovado' => 'aprovada', 'rejeitado' => 'recusada', 'cartao_credito' => 'cartão de crédito', 'cartao_debito' => 'cartão de débito', 'pix' => 'Pix', 'transferencia' => 'transferência'];

    public function chave(): string
    {
        return 'trilha';
    }

    public function permissoes(): array
    {
        return ['business_settings.access'];
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'de', 'rotulo' => 'De', 'tipo' => 'data', 'obrigatorio' => true, 'padrao' => now()->subDays(7)->toDateString()], ['nome' => 'ate', 'rotulo' => 'Até', 'tipo' => 'data', 'obrigatorio' => true, 'padrao' => now()->toDateString()]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $c = app(Trilha::class)->conferir($biz);
        $l = DB::table('fin_trilha as t')->leftJoin('users as u', 'u.id', '=', 't.user_id')->where('t.business_id', $biz)->whereBetween('t.quando', [self::data($d, 'de')->toDateString(), self::data($d, 'ate')->toDateString().' 23:59:59.999999'])
            ->orderByDesc('t.ordem')->limit(1000)->get(['t.ordem', 't.quando', 'u.first_name', 't.oque', 't.dados']);

        $dados = $l->map(fn ($x) => (array) json_decode((string) $x->dados, true));
        $ids = $dados->flatMap(fn (array $x) => [$x['id'] ?? null, $x['titulo_id'] ?? null])->filter()->unique()->all();
        $contas = DB::table('fin_titulos')->where('business_id', $biz)->whereIn('id', $ids)->pluck('numero', 'id')->all();
        $planos = DB::table('fin_planos_conta')->where('business_id', $biz)->pluck('nome', 'id')->all();
        $ler = fn (string $json): string => self::ler((array) json_decode($json, true), $contas, $planos);

        return $this->quadro(['Nº', 'Quando', 'Quem', 'O que', 'Dados'], $l->map(fn ($x) => [(string) $x->ordem, \Carbon\Carbon::parse($x->quando)->format('d/m/Y H:i:s'), (string) ($x->first_name ?? 'Sistema'), self::FEITO[$x->oque] ?? (string) $x->oque, $ler($x->dados)])->all(),
            [['Registros guardados', (string) $c['registros']], ['Situação', $c['quebra'] === null ? 'Inteira' : "Alterada a partir do nº {$c['quebra']}"]],
            $c['quebra'] === null ? [] : ['Alguém mudou ou apagou registro direto no banco de dados. Compare com a cópia de segurança.']);
    }

    /** O registro como a pessoa lê: "Conta R-1 · Situação: em aberto → quitada". O que foi guardado não muda. */
    private static function ler(array $d, array $contas, array $planos): string
    {
        $partes = [];
        $conta = $d['numero'] ?? $contas[$d['titulo_id'] ?? $d['id'] ?? 0] ?? null;
        if ($conta !== null && ! isset($d['rotina'])) {
            $partes[] = 'Conta '.$conta;
        }
        if (isset($d['estorno_de_id'])) {
            $partes[] = 'Desfaz o anterior';
        }
        $valor = fn (string $campo, mixed $v): string => match (true) {
            $v === null || $v === '' => 'vazio',
            in_array($campo, ['valor_total', 'valor_aberto', 'valor_baixa', 'juros', 'multa', 'desconto'], true) => self::reais(self::centavos($v)),
            $campo === 'plano_conta_id' => $planos[$v] ?? 'outra',
            in_array($campo, ['vencimento', 'data_baixa'], true) => \Carbon\Carbon::parse((string) $v)->format('d/m/Y'),
            $campo === 'competencia_mes' => \Carbon\Carbon::parse($v.'-01')->format('m/Y'),
            default => self::PALAVRAS[$v] ?? (string) $v,
        };
        foreach (self::CAMPOS as $campo => $nome) {
            if (array_key_exists($campo, $d['para'] ?? [])) {
                $partes[] = $nome.': '.$valor($campo, $d['de'][$campo] ?? null).' → '.$valor($campo, $d['para'][$campo]);
            } elseif (! empty($d[$campo]) && (float) $d[$campo] !== 0.0 || is_string($d[$campo] ?? null) && $d[$campo] !== '' && ! is_numeric($d[$campo])) {
                $partes[] = $nome.': '.$valor($campo, $d[$campo]);
            }
        }

        return implode(' · ', $partes);
    }
}

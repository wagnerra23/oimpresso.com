<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Chave para outro sistema criar e consultar cobrança (US-FIN-102). Só o hash fica guardado; a chave aparece uma vez. */
final class ChaveDeIntegracao extends Rotina
{
    public function chave(): string
    {
        return 'chave_de_integracao';
    }

    public function paraFazer(): array
    {
        return ['business_settings.access'];
    }

    public function permissoes(): array
    {
        return ['business_settings.access'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'acao', 'rotulo' => 'O que fazer', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => 'criar', 'opcoes' => [['id' => 'criar', 'texto' => 'Criar chave'], ['id' => 'revogar', 'texto' => 'Revogar chave']]],
            ['nome' => 'nome', 'rotulo' => 'Nome da chave nova', 'tipo' => 'texto', 'dica' => 'O sistema que vai usar.'],
            ['nome' => 'antiga', 'rotulo' => 'Chave a revogar', 'tipo' => 'escolha', 'opcoes' => DB::table('fin_chaves_integracao')->where('business_id', $biz)->whereNull('revogada_em')->orderBy('nome')->get(['id', 'nome', 'usada_em'])
                ->map(fn ($c) => ['id' => (int) $c->id, 'texto' => $c->nome.($c->usada_em ? ' · usada em '.self::dia($c->usada_em) : ' · nunca usada')])->all()],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$acao, $nome] = $this->conta($biz, $d);

        return $this->quadro(['Chave', 'O que acontece'], [[$nome, $acao === 'criar' ? 'Passa a criar e consultar cobrança desta empresa' : 'Para de funcionar na hora']], [], $acao === 'criar' ? ['A chave aparece uma vez só, depois de confirmar. Guarde em lugar seguro.'] : []);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$acao, $nome, $id] = $this->conta($biz, $d);
        if ($acao === 'revogar') {
            DB::table('fin_chaves_integracao')->where('business_id', $biz)->where('id', $id)->update(['revogada_em' => now(), 'updated_at' => now()]);

            return "Chave {$nome} revogada.";
        }
        $chave = 'fin_'.Str::random(48);
        DB::table('fin_chaves_integracao')->insert(['business_id' => $biz, 'nome' => $nome, 'chave' => hash('sha256', $chave), 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
        // Vai só para a tela de quem criou: o histórico da rotina guarda a frase sem ela.
        session()->flash('segredo', $chave);

        return "Chave {$nome} criada.";
    }

    /** @return array{0: string, 1: string, 2: int} */
    private function conta(int $biz, array $d): array
    {
        if (($d['acao'] ?? '') === 'revogar') {
            $c = DB::table('fin_chaves_integracao')->where('business_id', $biz)->whereNull('revogada_em')->where('id', (int) ($d['antiga'] ?? 0))->first(['id', 'nome']) ?? throw new \DomainException('Escolha a chave a revogar.');

            return ['revogar', (string) $c->nome, (int) $c->id];
        }
        $nome = mb_substr(trim((string) ($d['nome'] ?? '')), 0, 120);

        return $nome !== '' ? ['criar', $nome, 0] : throw new \DomainException('Dê um nome à chave.');
    }
}

<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Modules\Financeiro\Models\CentroCusto;

/** Cadastro dos centros de custo (US-FIN-107): criar, mudar o nome, tirar de uso e voltar. O que já foi dividido não muda. */
final class CentrosDeCusto extends Rotina
{
    private const ACOES = ['criar' => 'Criar um centro', 'renomear' => 'Mudar o nome', 'inativar' => 'Tirar de uso', 'ativar' => 'Voltar a usar'];

    private const FEITO = ['criar' => 'Centro criado', 'renomear' => 'Nome mudado para', 'inativar' => 'Centro fora de uso', 'ativar' => 'Centro de volta ao uso'];

    public function chave(): string
    {
        return 'centros_de_custo';
    }

    public function paraFazer(): array
    {
        return ['business_settings.access'];
    }

    public function nome(): string
    {
        return 'Centros de custo';
    }

    public function descricao(): string
    {
        return 'Cria e organiza os centros usados para dividir uma conta. O que já foi dividido não muda.';
    }

    public function permissoes(): array
    {
        return ['business_settings.access'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'acao', 'rotulo' => 'O que fazer', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => 'criar', 'opcoes' => array_map(fn (string $id, string $t) => ['id' => $id, 'texto' => $t], array_keys(self::ACOES), self::ACOES)],
            ['nome' => 'centro', 'rotulo' => 'Centro', 'tipo' => 'escolha', 'opcoes' => $this->centros($biz)->map(fn (CentroCusto $c) => ['id' => (int) $c->id, 'texto' => $c->nome.($c->ativo ? '' : ' (fora de uso)')])->values()->all(), 'dica' => 'Só para mudar um que já existe.'],
            ['nome' => 'nome', 'rotulo' => 'Nome', 'tipo' => 'texto', 'dica' => 'Para criar ou mudar o nome. Exemplo: Produção, Loja do centro, Administrativo.'],
        ];
    }

    /** @return \Illuminate\Support\Collection<int, CentroCusto> */
    private function centros(int $biz): \Illuminate\Support\Collection
    {
        return CentroCusto::query()->where('business_id', $biz)->orderBy('nome')->get()->toBase();
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$c, $nome, $ativo] = $this->conta($biz, $d);
        $diz = fn (string $n, bool $a) => $n.($a ? '' : ' (fora de uso)');

        return $this->quadro(['Hoje', 'Fica'], [[$c === null ? 'Não existe' : $diz($c->nome, $c->ativo), $diz($nome, $ativo)]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$c, $nome, $ativo] = $this->conta($biz, $d);
        ($c ?? new CentroCusto(['business_id' => $biz]))->fill(['nome' => $nome, 'ativo' => $ativo])->save();

        return self::FEITO[(string) $d['acao']].': '.$nome.'.';
    }

    /** @return array{0: CentroCusto|null, 1: string, 2: bool} o centro de hoje, e o nome e o uso que ficam */
    private function conta(int $biz, array $d): array
    {
        $acao = (string) ($d['acao'] ?? '');
        isset(self::ACOES[$acao]) || throw new \DomainException('Escolha o que fazer.');
        $todos = $this->centros($biz);
        $c = $acao === 'criar' ? null : ($todos->firstWhere('id', (int) ($d['centro'] ?? 0)) ?? throw new \DomainException('Escolha o centro.'));
        $nome = $c !== null && $acao !== 'renomear' ? $c->nome : trim((string) ($d['nome'] ?? ''));
        if ($nome === '' || mb_strlen($nome) > 100) {
            throw new \DomainException('Escreva o nome, com até 100 letras.');
        }
        if ($todos->contains(fn (CentroCusto $x) => $x->id !== $c?->id && mb_strtolower($x->nome) === mb_strtolower($nome))) {
            throw new \DomainException('Já existe um centro com este nome.');
        }

        return [$c, $nome, match ($acao) {
            'inativar' => false,
            'renomear' => (bool) $c?->ativo,
            default => true,
        }];
    }
}

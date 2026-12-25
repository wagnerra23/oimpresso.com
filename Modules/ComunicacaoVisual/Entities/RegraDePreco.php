<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;

/**
 * Regra de preço da gráfica (US-COMVIS-032). A conta mora em `Services/RegrasDePreco`.
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property string $tipo
 * @property string $nome
 * @property int|null $material_id
 * @property int|null $contato_id
 * @property string $a_partir_de
 * @property string $modo
 * @property string $valor
 * @property string|null $fator estrutura: distância entre travessas (m); LED: watts de cada módulo; letra e veículo: custo de cada peça (R$)
 * @property \Illuminate\Support\Carbon|null $vale_de
 * @property \Illuminate\Support\Carbon|null $vale_ate
 * @property bool $ativo
 */
class RegraDePreco extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)

    /** tipo => [nome na tela, modos aceitos] */
    public const TIPOS = [
        'faixa_m2' => ['Preço por faixa de m²', ['preco', 'percentual']],
        'faixa_unidade' => ['Preço por quantidade de peças', ['unidade']],
        'contrato' => ['Preço de contrato do cliente', ['preco']],
        'dificuldade' => ['Dificuldade do corte', ['percentual', 'm2', 'fixo']],
        'impressao' => ['Tipo de impressão', ['percentual', 'm2']],
        'urgencia' => ['Taxa de urgência', ['percentual']],
        'preparo' => ['Preparo por trabalho', ['fixo']],
        'pedido_minimo' => ['Pedido mínimo', ['fixo']],
        'margem_minima' => ['Margem mínima', ['percentual']],
        'instalacao_km' => ['Instalação: km rodado', ['unidade']],
        'instalacao_hora' => ['Instalação: hora de cada pessoa', ['unidade']],
        'instalacao_altura' => ['Instalação: trabalho em altura', ['percentual', 'fixo']],
        'instalacao_equipamento' => ['Instalação: equipamento', ['fixo']],
        'instalacao_horario' => ['Instalação: noite, fim de semana ou shopping', ['percentual']],
        'instalacao_diaria' => ['Instalação em outra cidade: diária de cada pessoa', ['unidade']],
        'instalacao_hospedagem' => ['Instalação em outra cidade: noite de cada pessoa', ['unidade']],
        'letra' => ['Letra caixa: preço por letra', ['unidade']],
        'veiculo' => ['Envelopamento: veículo e parte', ['unidade']],
        'estrutura' => ['Estrutura metálica', ['barra', 'metro']],
        'led' => ['Luminoso: módulo de LED', ['unidade']],
        'fonte' => ['Luminoso: fonte', ['unidade']],
        'custo_hora_campo' => ['Equipe de rua: custo da hora de cada pessoa', ['unidade']],
        'pagamento_instalacao' => ['Equipe de rua: valor pago por instalação', ['fixo']],
        'garantia_parte' => ['Garantia de cada parte, em meses', ['fixo']],
        'prazo_chamado' => ['Manutenção: horas para atender', ['fixo']],
        'multa_atraso' => ['Multa por dia de atraso, do contrato', ['percentual']],
        'alteracao_arte' => ['Alteração de arte além do combinado', ['fixo']],
    ];

    protected $table = 'comvis_regras_preco';

    protected $fillable = ['business_id', 'tipo', 'nome', 'material_id', 'contato_id', 'a_partir_de', 'modo', 'valor', 'fator', 'vale_de', 'vale_ate', 'ativo'];

    protected $casts = ['business_id' => 'integer', 'material_id' => 'integer', 'contato_id' => 'integer', 'a_partir_de' => 'decimal:3',
        'valor' => 'decimal:2', 'fator' => 'decimal:3', 'vale_de' => 'date', 'vale_ate' => 'date', 'ativo' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (RegraDePreco $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }
}

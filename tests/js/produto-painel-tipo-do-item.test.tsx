/**
 * UC-PIDX-56: o painel do produto (aba Dados) mostra o tipo do item e, só quando o produto veio do
 * Delphi, como o tipo era lá (nome e modelo, sem tradução). Âncora: as regras do tipo em
 * memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md.
 */
import { describe, it, expect, afterEach, vi } from 'vitest';
import { useState } from 'react';
import { render, screen, cleanup, fireEvent, within } from '@testing-library/react';
import PainelDetalheProduto from '@/Pages/Produto/_components/lista/PainelDetalhe';
import type { AbaDoDetalhe, DetalheProdutoDados } from '@/Pages/Produto/_components/lista/tipos';

const detalhe = (parte: Partial<DetalheProdutoDados> = {}): DetalheProdutoDados => ({
  id: 7,
  nome: 'Camiseta básica',
  sku: 'CAM-001',
  tipo: 'single',
  inativo: false,
  imagem: null,
  dados: {
    codigo_de_barras: 'C128',
    unidade: 'Unidade',
    unidade_curta: 'Un',
    marca: 'Hering',
    categoria: 'Camisetas',
    subcategoria: '',
    imposto: '',
    tipo_imposto: 'inclusive',
    peso: '',
    controla_estoque: true,
    alerta: null,
    validade: null,
    locais: ['Matriz'],
    nao_para_venda: false,
    garantia: null,
    tempo_preparo: null,
    descricao: '',
    campos: [],
  },
  variacoes: [{ nome: 'DUMMY', sku: 'CAM-001', imagens: [], grupos: [{ grupo: 'Atacado', preco: null }] }],
  composicao: [],
  composicao_total_exc: null,
  estoque: [],
  estoque_totais: null,
  fiscal: { ncm: '', cest: '', cfop_interno: '', cfop_externo: '', cst_csosn: '', cst_pis: '', cst_cofins: '', cst_ipi: '', origem: '0', origem_por_produto: false, link_modulo: null },
  prateleiras: { colunas: { prateleira: false, fileira: false, posicao: false }, linhas: [] },
  ...parte,
});

/** O painel com o dono da aba do lado de fora, como em `Produto/Index.tsx`. */
function Painel({
  d, abaInicial = 'dados', emiteNota = true, aoFechar, irPara,
}: { d: DetalheProdutoDados; abaInicial?: AbaDoDetalhe; emiteNota?: boolean; aoFechar: () => void; irPara: (u: string) => void }) {
  const [aba, setAba] = useState<AbaDoDetalhe>(abaInicial);
  return (
    <PainelDetalheProduto
      aberto
      detalhe={d}
      aba={aba}
      aoMudarAba={setAba}
      aoFechar={aoFechar}
      podeEditar
      podePrecos
      emiteNota={emiteNota}
      irPara={irPara}
    />
  );
}

function abrir(d: DetalheProdutoDados, opcoes: { abaInicial?: AbaDoDetalhe; emiteNota?: boolean } = {}) {
  const aoFechar = vi.fn();
  const irPara = vi.fn();
  render(<Painel d={d} abaInicial={opcoes.abaInicial} emiteNota={opcoes.emiteNota} aoFechar={aoFechar} irPara={irPara} />);
  return { aoFechar, irPara, painel: within(screen.getByRole('dialog')) };
}

afterEach(() => cleanup());

const comDados = (extra: Partial<DetalheProdutoDados['dados']>) => {
  const base = detalhe();
  return { ...base, dados: { ...base.dados, ...extra } };
};

describe('UC-PIDX-56 · tipo do item no painel', () => {
  it('mostra o tipo do item gravado', () => {
    const { painel } = abrir(comDados({ tipo_item: 'materia_prima' }));
    expect(painel.getByText('Tipo do item').parentElement?.textContent).toContain('Matéria-prima');
  });

  it('produto sem tipo mostra "Não informado"', () => {
    const { painel } = abrir(comDados({ tipo_item: null }));
    expect(painel.getByText('Tipo do item').parentElement?.textContent).toContain('Não informado');
  });

  it('mostra como o tipo veio do Delphi', () => {
    const { painel } = abrir(comDados({ tipo_item: 'uso_consumo', tipo_origem: { nome: 'Manutenção', modelo: 'BEMDECONSUMO' } }));
    expect(painel.getByText('Veio do Delphi como').parentElement?.textContent).toContain('Manutenção (modelo BEMDECONSUMO)');
  });

  it('produto que não veio do Delphi não mostra a linha', () => {
    const { painel } = abrir(comDados({ tipo_item: 'produto', tipo_origem: null }));
    expect(painel.queryByText('Veio do Delphi como')).toBeNull();
  });
});

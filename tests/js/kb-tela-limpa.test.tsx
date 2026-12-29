// @covers-us US-KB-001
// UC-KBV2-18 — lateral enxuta e texto sem marcas de markdown.
import { describe, it, expect, vi, afterEach } from 'vitest';
import * as React from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import CategorySidebar from '../../resources/js/Pages/kb/_components/CategorySidebar';
import { previa, semMarcas, semTituloRepetido } from '../../resources/js/Pages/kb/_lib/helpers';

afterEach(cleanup);

const etiquetas = Array.from({ length: 16 }, (_, i) => ({ tag: `etiqueta-${i + 1}`, count: 20 - i }));
const abrir = (activeTag: string | null = null) =>
  render(
    <CategorySidebar
      categories={[]} subcategories={[]} nodes={[]} activeCategorySlug="all" activeSubcategorySlug={null}
      expandedCats={{}} activeTag={activeTag} favorites={[]} recent={[]} tagsTop={etiquetas}
      onPickCategory={vi.fn()} onPickSubcategory={vi.fn()} onToggleExpand={vi.fn()} onPickTag={vi.fn()} onPickNode={vi.fn()}
    />,
  );
const visiveis = () => screen.getAllByRole('button', { name: /^etiqueta-/ }).length;

describe('UC-KBV2-18 — lateral enxuta', () => {
  it('os atalhos nascem recolhidos e não anunciam tecla sem função', () => {
    abrir();
    const bloco = screen.getByTestId('kb-atalhos') as HTMLDetailsElement;
    expect(bloco.open).toBe(false);
    expect(bloco.textContent).toContain('Favoritar');
    expect(bloco.textContent).not.toMatch(/Novo artigo|Perguntar/);
  });

  it('mostra 8 etiquetas e abre as outras em "Ver mais"', () => {
    abrir();
    expect(visiveis()).toBe(8);
    fireEvent.click(screen.getByRole('button', { name: 'Ver mais' }));
    expect(visiveis()).toBe(16);
  });

  it('a etiqueta que está filtrando nunca fica escondida', () => {
    abrir('etiqueta-12');
    expect(screen.getByRole('button', { name: /^etiqueta-12/ }).getAttribute('aria-pressed')).toBe('true');
  });
});

describe('UC-KBV2-18 — texto sem marcas de markdown', () => {
  it('tira crase, negrito, cerquilha, citação e endereço de link, e mantém o texto', () => {
    expect(semMarcas('# ADR\n> **Status**: `tax_rates` em [ADR 0093](x.md)')).toBe('ADR Status: tax_rates em ADR 0093');
    expect(semMarcas('nota C# e item #12')).toBe('nota C# e item #12');
  });

  it('a prévia não repete o título; resumo diferente fica inteiro', () => {
    expect(previa({ title: 'O `x` sai', excerpt: '# O `x` sai\n\nContexto' })).toBe('Contexto');
    expect(previa({ title: 'Nota', excerpt: 'Notas gerais' })).toBe('Notas gerais');
    expect(previa({ title: 'Outro', excerpt: 'Texto comum' })).toBe('Texto comum');
  });

  it('o corpo só perde o primeiro título quando ele repete o do leitor', () => {
    expect(semTituloRepetido('# O `x` sai\n\nCorpo', 'O x sai')).toBe('\nCorpo');
    expect(semTituloRepetido('# Diferente\nCorpo', 'O x sai')).toBe('# Diferente\nCorpo');
    expect(semTituloRepetido('## O x sai\nCorpo', 'O x sai')).toBe('## O x sai\nCorpo');
  });
});

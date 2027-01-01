/**
 * UC-SHELL-43 — o Fiscal por assunto: cada endereço marca o assunto e a tela certos, o título fala os dois,
 * e as abas que Notas recebidas e Certificado desenham na tela somem quando o menu já as mostra.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children, ...p }: { href: string; children: ReactNode }) => <a href={href} {...p}>{children}</a>,
  router: { visit: vi.fn() },
}));

import { AbasDoShell, enderecosDoMenu, ondeEstou, procurar, tituloDaTela, type MenuNovo, type TelaDoMenu } from '@/Components/cockpit/menu-por-ramo/menu';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';

const t = (nome: string, href: string, extra: Partial<TelaDoMenu> = {}): TelaDoMenu => ({ nome, href, inertia: true, ...extra });
const telas = [
  t('Notas emitidas', '/fiscal', { propria: 'Todas', dentro: [t('NF-e e NFC-e', '/fiscal/nfe'), t('NFS-e', '/fiscal/nfse', { tambem: ['/nfse'] }), t('Eventos', '/fiscal/eventos')] }),
  t('Notas recebidas', '/fiscal/dfe', { propria: 'Aguardando ciência', dentro: [t('Histórico', '/fiscal/dfe?tab=historico')] }),
  t('Fechamento do mês', '/fiscal/sped', { dentro: [t('SPED e livros', '/fiscal/sped'), t('Apuração do DAS', '/fiscal/das')] }),
  t('Configuração', '/nfe-brasil/tributacao', { dentro: [t('Tributação', '/nfe-brasil/tributacao'), t('Certificado e regime', '/fiscal/config'), t('Séries', '/fiscal/config?tab=series'), t('Ambiente', '/fiscal/config?tab=ambiente'), t('Opções do SPED', '/fiscal/config?tab=sped')] }),
];
const menu: MenuNovo = { topo: [], conta: [], grupos: [{ chave: 'fiscal', nome: 'Fiscal', icone: 'file-text', cor: 175, lugares: [{ chave: 'fiscal', nome: 'Fiscal', icone: 'file-text', acoes: [], telas }] }] };

afterEach(cleanup);

describe('UC-SHELL-43 · o Fiscal por assunto', () => {
  it.each([
    ['/fiscal', 'Notas emitidas', undefined],
    ['/fiscal?status=rejeitadas', 'Notas emitidas', undefined],
    ['/fiscal/nfe?focus=7', 'Notas emitidas', 'NF-e e NFC-e'],
    ['/nfse/12', 'Notas emitidas', 'NFS-e'],
    ['/fiscal/dfe?tab=pendente', 'Notas recebidas', undefined],
    ['/fiscal/dfe?tab=historico', 'Notas recebidas', 'Histórico'],
    ['/fiscal/sped', 'Fechamento do mês', 'SPED e livros'],
    ['/fiscal/das?anexo=I', 'Fechamento do mês', 'Apuração do DAS'],
    ['/nfe-brasil/tributacao', 'Configuração', 'Tributação'],
    ['/fiscal/config?tab=cert', 'Configuração', 'Certificado e regime'],
    ['/fiscal/config?tab=ambiente', 'Configuração', 'Ambiente'],
  ])('%s marca %s', (endereco, aba, filha) => {
    const onde = ondeEstou(menu, endereco);
    expect([onde?.aba?.nome, onde?.filha?.nome]).toEqual([aba, filha]);
  });

  it('o título fala o assunto ou o lugar, e a tela', () => {
    const titulo = (u: string) => { const x = tituloDaTela(ondeEstou(menu, u), u); return `${x?.title}${x?.suffix ?? ''}`; };
    expect(titulo('/fiscal/nfe')).toBe('Notas emitidas · NF-e e NFC-e');
    expect(titulo('/fiscal/sped')).toBe('Fiscal · SPED e livros');
  });

  it('a busca acha a tela que ficou na segunda linha', () => {
    expect(procurar(menu, 'sped')[0]?.tela.href).toBe('/fiscal/sped');
    expect(procurar(menu, 'eventos')[0]?.tela.href).toBe('/fiscal/eventos');
  });

  it.each([
    ['/fiscal/dfe', ['/fiscal/dfe?tab=pendente', '/fiscal/dfe?tab=historico']],
    ['/fiscal/config?tab=series', ['/fiscal/config?tab=cert', '/fiscal/config?tab=series', '/fiscal/config?tab=ambiente', '/fiscal/config?tab=sped']],
  ])('%s não repete as abas do menu, e sem menu em volta continua com elas', (tela, abas) => {
    const barra = <PageHeaderTabs ghosts={abas.map((href) => ({ key: href, label: href, href }))} activeGhostKey={tela} maxVisible={6} />;
    render(<AbasDoShell.Provider value={{ enderecos: enderecosDoMenu(menu), tela, anotar: () => undefined }}>{barra}</AbasDoShell.Provider>);
    expect(screen.queryAllByRole('tab')).toHaveLength(0);
    cleanup();
    render(barra);
    expect(screen.queryAllByRole('tab')).toHaveLength(abas.length);
  });
});

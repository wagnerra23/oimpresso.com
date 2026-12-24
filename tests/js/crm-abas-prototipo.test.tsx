/**
 * CRM — a lista do módulo (sidebar + abas do topo) segue o protótipo.
 *
 * [W] 2026-11-06: sidebar e abas mostram a MESMA lista, os ghosts do DataController. Fonte da ordem e
 * dos rótulos: `prototipo-ui/cowork/Wagner/crm-blade.jsx` (`ABAS` + `TITULOS`, barra "Telas do módulo
 * CRM"). O teste LÊ as duas pontas, para não virar um terceiro dono da lista.
 *
 * Diferenças declaradas, não escondidas:
 *  - "Funil" existe só em produção (US-CRM-092, ADR 0441) e fica depois do Painel.
 *  - "Meu dia", "Implantações", "Migração" e "Ajustes de venda" (US-CRM-099 a US-CRM-113) também só em
 *    produção, logo depois do Funil; as três primeiras só com a função ligada na empresa.
 *  - Comissões ainda não está no servidor: entra com a tela React dela, com a permissão da rota.
 *    Pedido de ordem entrou em 2026-11-27; Modelo de proposta, Marketplace B2B e Fontes e estágios
 *    em 2026-11-30.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

const raiz = resolve(__dirname, '../..');
const ler = (p: string) => readFileSync(resolve(raiz, p), 'utf8');
const SO_NO_SERVIDOR = ['Funil', 'Meu dia', 'Implantações', 'Migração', 'Ajustes de venda'];
const AINDA_FORA = ['Comissões'];

function abasDoPrototipo(): string[] {
  const src = ler('prototipo-ui/cowork/Wagner/crm-blade.jsx');
  const titulos = src.slice(src.indexOf('const TITULOS = {'), src.indexOf('};', src.indexOf('const TITULOS = {')));
  const mapa = Object.fromEntries([...titulos.matchAll(/(\w+):\s*"([^"]+)"/g)].map((m) => [m[1], m[2]]));
  const abas = src.slice(src.indexOf('const ABAS = ['), src.indexOf('];', src.indexOf('const ABAS = [')));
  return [...abas.matchAll(/"(\w+)"/g)].map((m) => mapa[m[1]]);
}

function ghostsDoServidor(): string[] {
  const src = ler('Modules/Crm/Http/Controllers/DataController.php');
  // A lista mora em DataController::abasDoCrm desde 2026-11-25 (CRM-01/02: aba filtrada pela
  // permissão da rota e marcada para recarregar quando a tela é Blade).
  const ini = src.indexOf('return array_values(array_filter([', src.indexOf('function abasDoCrm('));
  const bloco = src.slice(ini, src.indexOf(']));', ini));
  return [...bloco.matchAll(/\$aba\('[^']+', '([^']+)'/g)].map((m) => m[1]);
}

describe('CRM · lista do módulo igual ao protótipo', () => {
  it('controle: as duas leituras acharam o que deviam', () => {
    expect(abasDoPrototipo()).toHaveLength(14);
    expect(abasDoPrototipo()).not.toContain(undefined);
    const g = ghostsDoServidor();
    expect(g[0]).toBe('Painel');
    expect(g.at(-1)).toBe('Configurações');
  });

  it('mesmos rótulos e mesma ordem do protótipo, tirando o que está declarado acima', () => {
    const esperado = abasDoPrototipo().filter((l) => !AINDA_FORA.includes(l));
    expect(ghostsDoServidor().filter((l) => !SO_NO_SERVIDOR.includes(l))).toEqual(esperado);
  });

  it('o Funil, que só existe em produção, vem logo depois do Painel', () => {
    const g = ghostsDoServidor();
    expect(g.indexOf('Funil')).toBe(1);
  });
});

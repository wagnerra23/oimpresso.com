// @memcofre
//   tela: /crm/vendas/ajustes
//   module: Crm
//   stories: US-CRM-099 (AjustesDeVendasController) e os ajustes de US-CRM-101 a US-CRM-111
//   permissao: crm.vendas.gerir
//
// Liga as funções de venda e implantação da empresa e ajusta cada uma. Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Tudo nasce desligado. O assunto de uma função desligada não aparece na lista ao lado.

import AppShellV2 from '@/Layouts/AppShellV2';
import { useState, type ReactNode } from 'react';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CrmCorpo } from '../_components/vendas';
import { CrmCartao } from '../_components/CrmBlocos';
import { useEnviar } from '../_components/vendasUtil';
import { FormulariosDoSite } from './_components/FormulariosDoSite';
import { ContatosNovos, EquipesDeVenda, MetasEComissao } from './_components/Vendedores';
import { Funis, LimiteDeDesconto, MensagensPorEtapa, PerguntasPorRamo, RegrasAutomaticas, RoteirosDeDemonstracao, TabelaDePrecos } from './_components/FunisEPropostas';
import { Capacidade, Importacao, Modelos, TrilhasDeTreino } from './_components/ImplantacaoEImportacao';
import type { PropsDosAjustes } from './_components/tipos';

function Funcoes({ funcoes }: { funcoes: PropsDosAjustes['funcoes'] }) {
  const { ocupado, enviar } = useEnviar();
  const [mudando, setMudando] = useState<string | null>(null);
  return (
    <CrmCartao data-contract="ajustes-funcoes" titulo="Funções" nota={`${funcoes.filter((f) => f.ligado).length} de ${funcoes.length} ligadas`}>
      <p className="m-0 mb-2 text-sm text-muted-foreground">Cada função vale para a empresa toda. Desligada, as telas ficam como sempre foram e nada do que foi gravado se perde.</p>
      <ul className="m-0 list-none divide-y divide-border p-0">
        {funcoes.map((f) => (
          <Inline asChild key={f.recurso} align="start" justify="between" gap={4} className="py-3"><li>
            <Stack gap={1} className="min-w-0 flex-1"><Label variant="shadcn" htmlFor={`f-${f.recurso}`}>{f.nome}</Label><span id={`d-${f.recurso}`} className="text-sm text-muted-foreground">{f.efeito}</span></Stack>
            <Switch id={`f-${f.recurso}`} aria-describedby={`d-${f.recurso}`} checked={f.ligado} disabled={ocupado} aria-busy={ocupado && mudando === f.recurso}
              onCheckedChange={(v) => { setMudando(f.recurso); enviar('post', '/crm/vendas/ajustes/funcao', { recurso: f.recurso, ligado: v }); }} />
          </li></Inline>
        ))}
      </ul>
    </CrmCartao>
  );
}

export default function VendasAjustesIndex(p: PropsDosAjustes) {
  const [aba, setAba] = useState('funcoes');
  const on = Object.fromEntries(p.funcoes.map((f) => [f.recurso, f.ligado]));
  const { ajustes, equipe, ramos, funis } = p;
  const assuntos: Array<{ id: string; nome: string; tem: boolean; tela: () => ReactNode }> = [
    { id: 'funcoes', nome: 'Funções', tem: true, tela: () => <Funcoes funcoes={p.funcoes} /> },
    { id: 'funis', nome: 'Funis e etapas', tem: !!on.funis_proprios, tela: () => <Funis funis={funis} campos={p.campos} usos={p.usos} /> },
    { id: 'contatos', nome: 'Contatos novos', tem: !!on.distribuir_contatos, tela: () => <ContatosNovos ajustes={ajustes} equipe={equipe} ramos={ramos} /> },
    { id: 'formulario', nome: 'Formulário do site', tem: !!on.formulario_do_site, tela: () => <FormulariosDoSite formularios={p.formularios ?? []} equipe={equipe} /> },
    { id: 'importar', nome: 'Importar planilha', tem: !!on.importar_contatos, tela: () => <Importacao lotes={p.lotes} colunas={p.colunas} /> },
    { id: 'perguntas', nome: 'Perguntas e textos', tem: !!on.negocio_completo, tela: () => <Stack gap={4}><PerguntasPorRamo ajustes={ajustes} ramos={ramos} /><RoteirosDeDemonstracao ajustes={ajustes} ramos={ramos} /><MensagensPorEtapa ajustes={ajustes} funis={funis} /></Stack> },
    { id: 'proposta', nome: 'Preços e desconto', tem: !!on.proposta_com_itens, tela: () => <Stack gap={4}><TabelaDePrecos tabela={p.tabela} />{on.aprovar_desconto && <LimiteDeDesconto ajustes={ajustes} equipe={equipe} />}</Stack> },
    { id: 'equipes', nome: 'Equipes', tem: !!(on.visao_por_vendedor || on.metas_e_relatorios), tela: () => <EquipesDeVenda ajustes={ajustes} equipe={equipe} /> },
    { id: 'metas', nome: 'Metas e comissão', tem: !!on.metas_e_relatorios, tela: () => <MetasEComissao ajustes={ajustes} equipe={equipe} mesAtual={p.mes} /> },
    { id: 'regras', nome: 'Regras automáticas', tem: !!on.regras_automaticas, tela: () => <RegrasAutomaticas ajustes={ajustes} funis={funis} quando={p.quando} fazer={p.fazer} /> },
    { id: 'implantacao', nome: 'Implantação', tem: !!on.implantacao, tela: () => <Stack gap={4}><Capacidade ajustes={ajustes} equipe={equipe} /><Modelos modelos={p.modelos} ramos={ramos} /><TrilhasDeTreino ajustes={ajustes} /></Stack> },
  ];
  const vistos = assuntos.filter((a) => a.tem);
  const atual = vistos.find((a) => a.id === aba) ?? vistos[0]!;
  return (
    <Stack gap={0}>
      <CrmCabecalho aba="Ajustes de venda" acoes={<span />} />
      <CrmCorpo>
      <div className="grid items-start gap-4 md:grid-cols-[200px_minmax(0,1fr)]">
        <nav aria-label="Assuntos" data-contract="ajustes-assuntos" className="flex gap-1 overflow-x-auto md:sticky md:top-4 md:flex-col">
          {vistos.map((a) => (
            <button key={a.id} type="button" aria-current={a.id === atual.id ? 'page' : undefined} onClick={() => setAba(a.id)}
              className={`min-h-9 whitespace-nowrap rounded-md px-3 text-left text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring ${a.id === atual.id ? 'bg-muted font-medium text-foreground' : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'}`}>{a.nome}</button>
          ))}
        </nav>
        <div className="min-w-0">{atual.tela()}</div>
      </div>
      </CrmCorpo>
    </Stack>
  );
}

VendasAjustesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

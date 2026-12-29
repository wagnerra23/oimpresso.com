// Nome curto, área e ícone de cada módulo liberável, por CHAVE da permissão do pacote.
//
// Só apresentação: o rótulo oficial continua vindo do `superadmin_package()` de cada módulo e é o
// que aparece quando a chave não está neste mapa. Módulo novo não some da tela por falta de linha
// aqui, ele cai em "Outros módulos" com o próprio rótulo.

import { Boxes, CircleHelp, Factory, HeartPulse, Landmark, LayoutGrid, ReceiptText, ShoppingCart, Sparkles, Store, type LucideIcon } from 'lucide-react';

export interface ModuloDoPacote {
  chave: string;
  nome: string;
  area: string;
}

interface Area {
  nome: string;
  Icone: LucideIcon;
  modulos: Record<string, string>;
}

export const OUTROS = 'Outros módulos';
/** Chave gravada no pacote que nenhum módulo instalado declara: resto de módulo antigo. */
export const SEM_NOME = 'Sem nome no sistema';

export const AREAS: Area[] = [
  { nome: 'Comercial', Icone: ShoppingCart, modulos: { crm_module: 'CRM', compras_module: 'Compras', productcatalogue_module: 'Catálogo', woocommerce_module: 'WooCommerce', marketplaces_module: 'Marketplaces', whatsapp_module: 'WhatsApp' } },
  { nome: 'Financeiro', Icone: Landmark, modulos: { financeiro_module: 'Financeiro', recurringbilling_module: 'Cobrança recorrente', paymentgateway_module: 'Meios de pagamento' } },
  { nome: 'Fiscal', Icone: ReceiptText, modulos: { fiscal_module: 'Fiscal', nfse_module: 'NFS-e', nfebrasil_module: 'NF-e Brasil' } },
  { nome: 'Produção', Icone: Factory, modulos: { manufacturing_module: 'Fabricação', producao_module: 'Produção (PCP)', repair_module: 'Reparo', consultaos_module: 'Consulta de OS' } },
  { nome: 'Por ramo', Icone: Store, modulos: { comunicacao_visual_module: 'Comunicação visual', vestuario_module: 'Vestuário', oficina_auto_module: 'Oficina', restaurante_module: 'Restaurante' } },
  {
    nome: 'Saúde e associações',
    Icone: HeartPulse,
    modulos: {
      fisio_module: 'Fisioterapia',
      fisio_plano_gratis: 'Fisioterapia, plano grátis',
      clinica_module: 'Clínica',
      linhacuidado_module: 'Linha de cuidado',
      medicina_module: 'Medicina',
      nutricao_module: 'Nutrição',
      psicologia_module: 'Psicologia',
      servicosocial_module: 'Serviço social',
      terapiaocupacional_module: 'Terapia ocupacional',
      educacaofisica_module: 'Educação física',
      nucleopaciente_module: 'Histórico do paciente',
      diagnosticofibro_module: 'Diagnóstico de fibromialgia',
      associacoes_module: 'Associações',
      captacao_module: 'Captação',
      juridico_module: 'Jurídico',
      juridico_escritorio: 'Jurídico para escritórios',
      direitos_module: 'Direitos',
    },
  },
  { nome: 'Jana', Icone: Sparkles, modulos: { jana_module: 'Jana', jana_pro_module: 'Jana Pro' } },
  {
    nome: 'Gestão e apoio',
    Icone: LayoutGrid,
    modulos: {
      auditoria_module: 'Auditoria',
      essentials_module: 'Essenciais',
      officeimpresso_module: 'Office Impresso',
      connector_module: 'Conector',
      arquivos_module: 'Arquivos',
      ponto_module: 'Ponto',
      assetmanagement_module: 'Patrimônio',
      spreadsheet_module: 'Planilhas',
      governance_module: 'Governança',
      kb_module: 'Base de conhecimento',
      cms_module: 'Site (CMS)',
      project_mgmt_module: 'Forja',
      vozdocliente_module: 'Voz do cliente',
    },
  },
];

const POR_CHAVE = new Map(AREAS.flatMap((a) => Object.entries(a.modulos).map(([chave, nome]) => [chave, { nome, area: a.nome }] as const)));

/** O backend manda a própria chave como rótulo quando nenhum módulo instalado a declara. */
export function descreverModulo(chave: string, rotulo: string): ModuloDoPacote {
  if (rotulo === chave) return { chave, nome: chave, area: SEM_NOME };
  return { chave, ...(POR_CHAVE.get(chave) ?? { nome: rotulo, area: OUTROS }) };
}

export interface GrupoDeModulos {
  area: string;
  Icone: LucideIcon;
  modulos: ModuloDoPacote[];
}

/** Módulos por área, na ordem fixa das áreas; área sem módulo não aparece. */
export function porArea(modulos: ModuloDoPacote[]): GrupoDeModulos[] {
  return [...AREAS, { nome: OUTROS, Icone: Boxes }, { nome: SEM_NOME, Icone: CircleHelp }]
    .map(({ nome, Icone }) => ({ area: nome, Icone, modulos: modulos.filter((m) => m.area === nome) }))
    .filter((g) => g.modulos.length > 0);
}

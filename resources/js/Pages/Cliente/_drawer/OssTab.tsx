// Wave D — Tab "OSs" wrapper (drawer 760px Cliente)
// Refs: ADR 0179 (paradigma drawer substitui Show.tsx full-page) + Charter Index.charter.md v3.
// Missao: empacotar as 8 sub-tabs operacionais Wave Final 2026-05-21 (PRs #1298-1307) dentro
// do drawer 760px. Layout (desde 2026-12-02, G-16): sub-abas na horizontal + conteúdo na largura toda,
// como o protótipo cliente-drawer760.jsx. Até essa data: nav vertical 120px + content 640px (decisao Wave D
// final — alternativa A do RUNBOOK §4 Wave D, pattern Linear/Notion + protótipo Cowork
// `prototipo-ui/cowork/Wagner/legado/clientes/clientes-tabs.jsx`).
//
// Restrições Tier 0 (ADR 0093): este wrapper é puramente client-side; multi-tenant
// continua garantido nos controllers backend que cada sub-tab consome
// (ContactController, SellController, DocumentAndNoteController, AuditEntryService...).
// Cada sub-componente em `_show/*` já foi mergeado preservando paradigma — NAO modificamos.
//
// Pegadinhas:
// - Sub-tabs com payload defer (Activities/Pessoas/Subscriptions/Rewards) recebem `undefined`
//   por ora; renderizam empty-state ou skeleton graceful. Wave futura pode injetar via
//   ContactController::index expandido.
// - (até 2026-12-02) 120 + 640 = 760: cabia no drawer. Hoje o scroll vertical é o do painel da gaveta; tabelas
//   largas (Sales/Payments/Documents) — sem scroll horizontal global no drawer.
// - Acessibilidade: barra de sub-abas role=tablist com buttons role=tab; aria-selected
//   marca tab ativa; aria-label="Sub-abas operacionais" pra screen readers.

import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';

import ExtratoResumoTab, { type ExtratoResumo } from './ExtratoResumoTab';
import SalesTab from '../_show/SalesTab';
import PaymentsTab from '../_show/PaymentsTab';
import DocumentsTab from '../_show/DocumentsTab';
import PessoasContatoTab from '../_show/PessoasContatoTab';
import AutorizadosCrediario from '../_show/AutorizadosCrediario';
import DadosPessoaisDoCliente from '../_show/DadosPessoaisDoCliente';
import SubscriptionsTab from '../_show/SubscriptionsTab';
import RewardPointsTab from '../_show/RewardPointsTab';
import AuditoriaTab from './AuditoriaTab';
import type { ContactInfo } from './IdentificacaoTab';

// Wagner 2026-05-27 -- iteracao 2: removido sub-tab `placas` (promovido pra
// tab principal acessado via botao header) + removido sub-tab `activities`
// (duplicava `Auditoria` -- mesma fonte `activity_log` Spatie).
// Wagner 2026-06-13: `auditoria` ENTRA aqui como sub-aba de Operações (antes era
// chip flutuante no header — "chips e abas são a mesma coisa, integrar").
export type OssSubTabKey =
  | 'ledger'
  | 'sales'
  | 'payments'
  | 'documents'
  | 'persons'
  | 'subscriptions'
  | 'rewards'
  | 'auditoria';

export interface OssTabProps {
  contact: ContactInfo;
  /**
   * Sub-aba controlada de fora (Wagner 2026-06-01): o chip "📎 N anexos" do
   * header do drawer (Index.tsx) passa `activeSubTab='documents'` pra cair
   * direto nos anexos. Se ausente, OssTab usa estado interno (default 'ledger').
   */
  activeSubTab?: OssSubTabKey;
  /** Reporta troca de sub-aba (clique interno) pro pai manter sync — highlight do chip. */
  onSubTabChange?: (key: OssSubTabKey) => void;
  /** Wagner 2026-06-01 — repassa a contagem viva de anexos pro header (chip "📎 N anexos"). */
  onDocumentsCountChange?: (count: number) => void;
  /**
   * Permissoes injetadas pelo Index.tsx (Wave futura pode estender ContactController::index).
   * Por ora todas default false — sub-tabs operam em modo read-only.
   */
  permissions?: {
    view_sell?: boolean;
    upload?: boolean;
    delete_document?: boolean;
    edit_note?: boolean;
  };
  /** UC-SEGU-41 — false: sem Extrato, Vendas, Pagamentos, Assinaturas nem Pontos (o servidor recusa essas leituras). */
  verValores?: boolean;
  /**
   * G-17 (2026-12-16) — números do resumo do Extrato (vêm da linha do cliente na lista).
   * Ausente = zeros; a lista de lançamentos busca sozinha.
   */
  resumo?: ExtratoResumo;
}

const RESUMO_VAZIO: ExtratoResumo = {
  totalOs: 0,
  osAbertas: 0,
  osAtrasadas: 0,
  valorTotal: 0,
  saldoDevedor: 0,
  creditoAFavor: 0,
  lastPurchaseAt: null,
};

const SUB_TABS: Array<{ key: OssSubTabKey; label: string }> = [
  { key: 'ledger', label: 'Extrato' },
  { key: 'sales', label: 'Vendas' },
  { key: 'payments', label: 'Pagamentos' },
  { key: 'documents', label: 'Documentos' },
  { key: 'persons', label: 'Pessoas' },
  { key: 'subscriptions', label: 'Assinaturas' },
  { key: 'rewards', label: 'Pontos' },
  { key: 'auditoria', label: 'Auditoria' },
];

const SEM_VALORES: OssSubTabKey[] = ['documents', 'persons', 'auditoria'];

export default function OssTab({
  contact,
  activeSubTab: pedida,
  onSubTabChange,
  onDocumentsCountChange,
  permissions = {},
  verValores = true,
  resumo,
}: OssTabProps) {
  const abas = verValores ? SUB_TABS : SUB_TABS.filter((t) => SEM_VALORES.includes(t.key));
  const activeSubTab = pedida && !abas.some((t) => t.key === pedida) ? 'documents' : pedida;
  // Estado interno = fallback quando OssTab roda sem controle externo. Quando o
  // pai passa `activeSubTab` (Index.tsx via chip header), ELE manda na renderização.
  const [internalActive, setInternalActive] = useState<OssSubTabKey>(verValores ? 'ledger' : 'documents');
  const active = activeSubTab ?? internalActive;

  const selectSubTab = (key: OssSubTabKey) => {
    setInternalActive(key);
    onSubTabChange?.(key);
  };

  return (
    <Stack
      gap={3}
      className="min-h-[480px]"
      data-testid="oss-tab-root"
      role="tabpanel"
      aria-label="Operacoes do cliente"
    >
      {/* G-16 (2026-12-02) — sub-abas na HORIZONTAL, abaixo das abas do cadastro, como o protótipo
          (`cliente-drawer760.jsx` · CdOperacoes, `CliTabs size="sm" wrap`): 12px, 30px de altura, 14px de lado,
          ativa em texto escuro 600 com sublinhado roxo, sem ícone. Até essa data era um trilho vertical de 120px
          com ícones à esquerda. Mesmas 8 sub-abas, mesmo controle pelo topo da gaveta. */}
      <Inline
        gap={0}
        wrap
        className="border-b border-border"
        aria-label="Sub-abas operacionais"
        role="tablist"
      >
        {abas.map((t) => {
          const isActive = active === t.key;
          return (
            <button
              key={t.key}
              type="button"
              role="tab"
              onClick={() => selectSubTab(t.key)}
              aria-selected={isActive}
              aria-controls={`oss-subpanel-${t.key}`}
              data-testid={`oss-subtab-${t.key}`}
              className={
                'h-[30px] -mb-px whitespace-nowrap border-b-2 px-[14px] text-[12px] transition-colors ' +
                (isActive
                  ? 'border-primary font-semibold text-foreground'
                  : 'border-transparent font-medium text-[color:var(--text-dim)] hover:text-foreground')
              }
            >
              {t.label}
            </button>
          );
        })}
      </Inline>

      {/* Conteúdo da sub-aba ativa, na largura toda da gaveta */}
      <div
        className="min-w-0"
        id={`oss-subpanel-${active}`}
        role="tabpanel"
        aria-labelledby={`oss-subtab-${active}`}
      >
        {active === 'ledger' && (
          // G-17 — resumo na forma do protótipo; período, formato, PDF e e-mail ficam na página cheia.
          <ExtratoResumoTab contactId={contact.id} resumo={resumo ?? RESUMO_VAZIO} />
        )}
        {active === 'sales' && (
          // Fix 2026-06-08: no drawer, SalesTab busca os dados sozinho via
          // `jsonEndpoint` (self-fetch). Sem isso recebia sales=undefined e
          // ficava preso no skeleton — "as vendas não aparecem no cadastro".
          <SalesTab
            contactId={contact.id}
            jsonEndpoint={`/cliente/${contact.id}/sales-json`}
          />
        )}
        {active === 'payments' && (
          <PaymentsTab
            contactId={contact.id}
            canViewSell={permissions.view_sell ?? false}
          />
        )}
        {active === 'documents' && (
          <DocumentsTab
            contactId={contact.id}
            permissions={{
              upload: permissions.upload ?? false,
              delete_document: permissions.delete_document ?? false,
              edit_note: permissions.edit_note ?? false,
            }}
            onCountChange={onDocumentsCountChange}
          />
        )}
        {/* Wagner 2026-05-27 iteracao 2: `placas` virou tab principal acessada
            via botao header; `activities` consolidada com tab principal `Auditoria`. */}
        {active === 'persons' && (
          <>
            {/* Crediário da loja: some sozinho com a chave `crediario` desligada. */}
            <AutorizadosCrediario contactId={contact.id} />
            <PessoasContatoTab contactId={contact.id} />
          </>
        )}
        {/* Fix 2026-06-08: passa contactId pro self-fetch (sem prop = busca o endpoint JSON,
            em vez de ficar preso no skeleton "Carregando…"). */}
        {active === 'subscriptions' && <SubscriptionsTab contactId={contact.id} />}
        {active === 'rewards' && <RewardPointsTab contactId={contact.id} />}
        {/* Wagner 2026-06-13: Auditoria integrada ao rail de Operações (saiu do chip). */}
        {/* Consentimento e pedido de apagar: some sozinho com a chave `dados_do_cliente` desligada. */}
        {active === 'auditoria' && <DadosPessoaisDoCliente contactId={contact.id} />}
        {active === 'auditoria' && <AuditoriaTab contact={{ id: contact.id }} />}
      </div>
    </Stack>
  );
}

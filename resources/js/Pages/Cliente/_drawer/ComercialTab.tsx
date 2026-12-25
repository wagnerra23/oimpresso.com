// Wave C-FE — ComercialTab.tsx
//
// Tab 4 do drawer 760px Cliente. Limite, prazo, tabela preço, pgto, obs comercial.
// Refs: ADR 0179 · Charter Index.charter.md v3 · HANDOFF_CLIENTES.md §2.4
// Cowork blueprint: prototipo-ui/cowork/Wagner/legado/clientes/clientes-drawer.jsx (MORTO 2026-08-13 — sem fonte no repo)::SectionComercial
//
// Contrato:
//   PATCH /cliente/{id}/comercial  body: { limite_credito, prazo_padrao_dias, customer_group_id, pgto_padrao, mensagem_venda, obs_comercial }
//
// Pegadinhas:
//  - limite_credito é em reais, com centavos (opcional, vazio = sem limite)
//  - prazo é INTEGER em dias
//  - Tabela de preço: customer_group_id REAL (FK customer_groups) — lista vem
//    via prop `priceGroups` (id+name do business, multi-tenant scope). Substitui
//    o antigo dropdown fake hardcoded `tabela_preco_padrao`.
//  - Pgto: pix/boleto/cartao/dinheiro/transferencia (5 valores)
//  - Mensagem para a venda: textarea livre, exibida como alerta ao vendedor no POS
//  - Obs comercial: textarea livre
//  - Autosave on blur (debounce 800ms) + optimistic UI + rollback 4xx/5xx

import { useCallback, useEffect, useRef, useState } from 'react';
import { Loader2, AlertCircle, CheckCircle2 } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Label } from '@/Components/ui/label';
import { Grid } from '@/Components/layout';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';

export interface PriceGroupOption {
  id: number;
  name: string;
}

export interface ContactInfo {
  id: number;
  limite_credito?: number | null;
  prazo_padrao_dias?: number | null;
  // Tabela de preço REAL (FK customer_groups). Fonte de verdade do drawer.
  customer_group_id?: number | null;
  // P-087 — tabela própria do cliente (FK selling_price_groups); vale no lugar da do grupo.
  selling_price_group_id?: number | null;
  pgto_padrao?: string | null;
  // Mensagem exibida como alerta ao vendedor no POS (migrado do Delphi).
  mensagem_venda?: string | null;
  obs_comercial?: string | null;
  // P-086 — % de desconto no boleto pago até o vencimento (Delphi BOLETO_PERC_DESCONTO_PADRAO).
  boleto_desconto_pontualidade_pct?: number | null;
  // P-025 — sinal mínimo do cliente (%); vazio = segue a empresa, 0 = sem sinal.
  sinal_minimo_pct?: number | null;
}

export interface ComercialTabProps {
  contact: ContactInfo;
  /**
   * Tabelas de preço REAIS do business (customer_groups id+name). Lista
   * server-side (ContactController::index, scope business_id). Substitui o
   * dropdown fake hardcoded. `undefined`/`[]` → dropdown vazio com aviso.
   */
  priceGroups?: PriceGroupOption[];
  /** P-087 — tabelas de preço (selling_price_groups) do business. */
  sellingPriceGroups?: PriceGroupOption[];
  onSaved?: (field: string, value: unknown) => void;
  disabled?: boolean;
  /** A empresa escondeu o limite da função de quem está aqui: o campo diz isso no lugar de parecer vazio. */
  limiteEscondido?: boolean;
}

const DEBOUNCE_MS = 800;

const PGTO_OPTIONS: Array<{ value: string; label: string }> = [
  { value: 'pix', label: 'PIX' },
  { value: 'boleto', label: 'Boleto' },
  { value: 'cartao', label: 'Cartão' },
  { value: 'dinheiro', label: 'Dinheiro' },
  { value: 'transferencia', label: 'Transferência' },
];

function getCsrfToken(): string {
  return (
    (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? ''
  );
}

function toNumberOrNull(v: string): number | null {
  if (v === '' || v == null) return null;
  const n = parseInt(v.replace(/\D/g, ''), 10);
  return Number.isFinite(n) ? n : null;
}

// Limite em reais, com centavos. Tirar tudo que não é dígito transformava 1500,50 em 150050 só de sair do
// campo. Mesma leitura do servidor (ClienteAutosaveController::reais). O que não é número vai como foi
// digitado, para o servidor recusar: virar null apagaria o limite (vazio = sem limite).
function toReais(v: string): number | string | null {
  const t = v.trim();
  if (t === '') return null;
  const limpo = /^(\d{1,3}(\.\d{3})+|\d+),\d{0,2}$/.test(t) || /^\d{1,3}(\.\d{3})+$/.test(t)
    ? t.replace(/\./g, '').replace(',', '.')
    : t;
  const n = Number(limpo);
  return Number.isFinite(n) ? n : t;
}

// Aceita "5", "5,5" ou "5.25" → número com até 2 casas; vazio → null (sem desconto).
function toPctOrNull(v: string): number | null {
  const t = v.trim().replace(',', '.');
  if (t === '') return null;
  const n = Number(t);
  return Number.isFinite(n) ? Math.round(n * 100) / 100 : null;
}

function pctToInput(v: number | null | undefined): string {
  return v != null ? String(v).replace('.', ',') : '';
}

// Sentinel pro item "sem tabela" — shadcn Select proíbe SelectItem value="".
const NO_GROUP = '__none__';

export default function ComercialTab({
  contact,
  priceGroups = [],
  sellingPriceGroups = [],
  onSaved,
  disabled = false,
  limiteEscondido = false,
}: ComercialTabProps) {
  const [limite, setLimite] = useState<string>(pctToInput(contact.limite_credito));
  const [prazo, setPrazo] = useState<string>(
    contact.prazo_padrao_dias != null ? String(contact.prazo_padrao_dias) : ''
  );
  // customer_group_id real (FK customer_groups). Armazenado como string no
  // Select (NO_GROUP = sem tabela); convertido pra number|null no autosave.
  const [grupoPreco, setGrupoPreco] = useState<string>(
    contact.customer_group_id != null ? String(contact.customer_group_id) : NO_GROUP
  );
  const [tabelaPropria, setTabelaPropria] = useState<string>(
    contact.selling_price_group_id != null ? String(contact.selling_price_group_id) : NO_GROUP
  );
  const [pgto, setPgto] = useState<string>(contact.pgto_padrao ?? '');
  const [mensagemVenda, setMensagemVenda] = useState<string>(contact.mensagem_venda ?? '');
  const [obs, setObs] = useState<string>(contact.obs_comercial ?? '');
  const [descontoBoleto, setDescontoBoleto] = useState<string>(
    pctToInput(contact.boleto_desconto_pontualidade_pct)
  );

  const [sinal, setSinal] = useState<string>(pctToInput(contact.sinal_minimo_pct));

  const [savingField, setSavingField] = useState<string | null>(null);
  const [savedField, setSavedField] = useState<string | null>(null);
  const [errorField, setErrorField] = useState<{ field: string; message: string } | null>(null);

  const debounceTimersRef = useRef<Record<string, ReturnType<typeof setTimeout>>>({});
  const previousValuesRef = useRef<Record<string, unknown>>({});

  useEffect(() => {
    setLimite(pctToInput(contact.limite_credito));
    setPrazo(contact.prazo_padrao_dias != null ? String(contact.prazo_padrao_dias) : '');
    setGrupoPreco(contact.customer_group_id != null ? String(contact.customer_group_id) : NO_GROUP);
    setTabelaPropria(contact.selling_price_group_id != null ? String(contact.selling_price_group_id) : NO_GROUP);
    setPgto(contact.pgto_padrao ?? '');
    setMensagemVenda(contact.mensagem_venda ?? '');
    setObs(contact.obs_comercial ?? '');
    setDescontoBoleto(pctToInput(contact.boleto_desconto_pontualidade_pct));
    setSinal(pctToInput(contact.sinal_minimo_pct));
    setErrorField(null);
    setSavedField(null);
  }, [contact.id]);

  const rollbackField = useCallback((field: string, prev: unknown) => {
    if (field === 'limite_credito') setLimite(pctToInput(prev as number | null));
    else if (field === 'prazo_padrao_dias') setPrazo(prev != null ? String(prev) : '');
    else if (field === 'customer_group_id') setGrupoPreco(prev != null ? String(prev) : NO_GROUP);
    else if (field === 'selling_price_group_id') setTabelaPropria(prev != null ? String(prev) : NO_GROUP);
    else if (field === 'pgto_padrao') setPgto((prev as string) ?? '');
    else if (field === 'mensagem_venda') setMensagemVenda((prev as string) ?? '');
    else if (field === 'obs_comercial') setObs((prev as string) ?? '');
    else if (field === 'boleto_desconto_pontualidade_pct') setDescontoBoleto(pctToInput(prev as number | null));
    else if (field === 'sinal_minimo_pct') setSinal(pctToInput(prev as number | null));
  }, []);

  const performSave = useCallback(
    async (field: string, value: unknown, prev: unknown) => {
      if (disabled) return;
      setSavingField(field);
      setErrorField(null);
      try {
        const r = await fetch(`/cliente/${contact.id}/comercial`, {
          method: 'PATCH',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': getCsrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify({ [field]: value }),
        });
        if (!r.ok) {
          rollbackField(field, prev);
          let msg = `Erro ${r.status} ao salvar.`;
          if (r.status === 422) {
            const j = await r.json().catch(() => ({}));
            msg = j?.errors?.[field]?.[0] ?? j?.message ?? msg;
          } else if (r.status === 403) msg = 'Sem permissão.';
          else if (r.status === 404) msg = 'Cliente não encontrado.';
          setErrorField({ field, message: msg });
           
          console.error(`[ComercialTab] autosave ${field} falhou`, { status: r.status });
          return;
        }
        setSavedField(field);
        setTimeout(() => setSavedField((c) => (c === field ? null : c)), 1800);
        onSaved?.(field, value);
      } catch (err) {
        rollbackField(field, prev);
        setErrorField({ field, message: 'Falha de rede. Tente de novo.' });
         
        console.error(`[ComercialTab] autosave ${field} network`, err);
      } finally {
        setSavingField((c) => (c === field ? null : c));
      }
    },
    [contact.id, disabled, onSaved, rollbackField]
  );

  const scheduleAutosave = useCallback(
    (field: string, value: unknown, prev: unknown) => {
      if (debounceTimersRef.current[field]) clearTimeout(debounceTimersRef.current[field]);
      previousValuesRef.current[field] = prev;
      debounceTimersRef.current[field] = setTimeout(() => {
        performSave(field, value, previousValuesRef.current[field]);
      }, DEBOUNCE_MS);
    },
    [performSave]
  );

  useEffect(() => {
    return () => {
      Object.values(debounceTimersRef.current).forEach((t) => clearTimeout(t));
    };
  }, []);

  const handleBlurNumber = useCallback(
    (field: 'limite_credito' | 'prazo_padrao_dias', stringValue: string) => {
      const prev = previousValuesRef.current[field];
      const numValue = field === 'limite_credito' ? toReais(stringValue) : toNumberOrNull(stringValue);
      if (debounceTimersRef.current[field]) {
        clearTimeout(debounceTimersRef.current[field]);
        delete debounceTimersRef.current[field];
      }
      performSave(field, numValue, prev);
    },
    [performSave]
  );

  const handleBlurText = useCallback(
    (field: string, value: string) => {
      const prev = previousValuesRef.current[field];
      if (debounceTimersRef.current[field]) {
        clearTimeout(debounceTimersRef.current[field]);
        delete debounceTimersRef.current[field];
      }
      performSave(field, value, prev);
    },
    [performSave]
  );

  const handlePgtoChange = useCallback(
    (v: string) => {
      const prev = pgto;
      if (prev === v) return;
      setPgto(v);
      performSave('pgto_padrao', v, prev);
    },
    [pgto, performSave]
  );

  // Tabela de preço REAL: converte string do Select (NO_GROUP | id) pra
  // number|null antes de salvar `customer_group_id`. prev preserva o valor
  // STRING anterior pra rollback fiel.
  const handleGrupoPrecoChange = useCallback(
    (v: string) => {
      const prev = grupoPreco;
      if (prev === v) return;
      setGrupoPreco(v);
      const id = v === NO_GROUP ? null : Number.parseInt(v, 10);
      const prevId = prev === NO_GROUP ? null : Number.parseInt(prev, 10);
      performSave('customer_group_id', id, prevId);
    },
    [grupoPreco, performSave]
  );

  // P-087 — tabela própria: mesmo vaivém string↔number|null do grupo.
  const handleTabelaPropriaChange = useCallback(
    (v: string) => {
      const prev = tabelaPropria;
      if (prev === v) return;
      setTabelaPropria(v);
      const id = v === NO_GROUP ? null : Number.parseInt(v, 10);
      const prevId = prev === NO_GROUP ? null : Number.parseInt(prev, 10);
      performSave('selling_price_group_id', id, prevId);
    },
    [tabelaPropria, performSave]
  );

  const rotulo = 'mb-1 text-[10.5px] font-normal uppercase tracking-[.06em] leading-normal text-[var(--text-dim)]';

  return (
    <div className="space-y-[14px]">
      {/* G-07 (2026-12-02) — ordem e forma do protótipo `cliente-drawer760.jsx` (CdComercial): Limite · Prazo ·
          Tabela de preço · Forma de pagamento em meia largura, depois Mensagem e Observações. Os campos que só a
          produção tem (tabela própria, desconto no boleto, sinal mínimo — D-02) ficam entre os dois grupos.
          Rótulo 10.5px em caixa alta e a dica embaixo do campo (`.cd-f-l`/`.cd-f-h`). Nada muda no que é gravado. */}
      <Grid gap={3} className="md:grid-cols-2">
        <div>
          <Label variant="shadcn" htmlFor="cm-limite" className={rotulo}>
            Limite de crédito
          </Label>
          <Input
            variant="cowork"
            id="cm-limite"
            value={limite}
            placeholder={limiteEscondido ? 'Escondido para a sua função' : '0'}
            disabled={disabled || limiteEscondido}
            inputMode="decimal"
            onChange={(e) => {
              const prev = limite;
              const v = e.target.value.replace(/[^\d.,]/g, '');
              setLimite(v);
              scheduleAutosave('limite_credito', toReais(v), toReais(prev));
            }}
            onBlur={(e) => handleBlurNumber('limite_credito', e.target.value)}
          />
          <FieldStatus
            hint={limiteEscondido ? 'Quem vê o limite pode mudar.' : 'Em reais · vazio = sem limite'}
            saving={savingField === 'limite_credito'}
            saved={savedField === 'limite_credito'}
            backendError={errorField?.field === 'limite_credito' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="cm-prazo" className={rotulo}>
            Prazo padrão (dias)
          </Label>
          <Input
            variant="cowork"
            id="cm-prazo"
            value={prazo}
            placeholder="30"
            disabled={disabled}
            inputMode="numeric"
            onChange={(e) => {
              const prev = prazo;
              const v = e.target.value.replace(/\D/g, '');
              setPrazo(v);
              scheduleAutosave('prazo_padrao_dias', toNumberOrNull(v), toNumberOrNull(prev));
            }}
            onBlur={(e) => handleBlurNumber('prazo_padrao_dias', e.target.value)}
          />
          <FieldStatus
            saving={savingField === 'prazo_padrao_dias'}
            saved={savedField === 'prazo_padrao_dias'}
            backendError={errorField?.field === 'prazo_padrao_dias' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="cm-tabela" className={rotulo}>
            Tabela de preço
          </Label>
          <Select
            value={grupoPreco}
            onValueChange={handleGrupoPrecoChange}
            disabled={disabled || priceGroups.length === 0}
          >
            <SelectTrigger id="cm-tabela" variant="cowork" className="w-full">
              <SelectValue placeholder="Selecionar tabela" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={NO_GROUP}>Sem tabela (preço padrão)</SelectItem>
              {priceGroups.map((g) => (
                <SelectItem key={g.id} value={String(g.id)}>
                  {g.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldStatus
            hint={priceGroups.length === 0 ? 'Nenhuma tabela de preço cadastrada neste negócio.' : 'Grupo de cliente do ERP'}
            saving={savingField === 'customer_group_id'}
            saved={savedField === 'customer_group_id'}
            backendError={errorField?.field === 'customer_group_id' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="cm-pgto" className={rotulo}>
            Forma de pagamento preferida
          </Label>
          <Select
            value={pgto}
            onValueChange={handlePgtoChange}
            disabled={disabled}
          >
            <SelectTrigger id="cm-pgto" variant="cowork" className="w-full">
              <SelectValue placeholder="Selecionar forma de pagamento" />
            </SelectTrigger>
            <SelectContent>
              {PGTO_OPTIONS.map((o) => (
                <SelectItem key={o.value} value={o.value}>
                  {o.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldStatus
            saving={savingField === 'pgto_padrao'}
            saved={savedField === 'pgto_padrao'}
            backendError={errorField?.field === 'pgto_padrao' ? errorField.message : null}
          />
        </div>

        <div className="md:col-span-2">
          <Label variant="shadcn" htmlFor="cm-tabela-propria" className={rotulo}>
            Tabela própria do cliente
          </Label>
          <Select
            value={tabelaPropria}
            onValueChange={handleTabelaPropriaChange}
            disabled={disabled || sellingPriceGroups.length === 0}
          >
            <SelectTrigger id="cm-tabela-propria" variant="cowork" className="w-full">
              <SelectValue placeholder="Selecionar tabela" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={NO_GROUP}>Usar a tabela do grupo</SelectItem>
              {sellingPriceGroups.map((g) => (
                <SelectItem key={g.id} value={String(g.id)}>
                  {g.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldStatus
            hint="Vale no lugar da tabela do grupo"
            saving={savingField === 'selling_price_group_id'}
            saved={savedField === 'selling_price_group_id'}
            backendError={errorField?.field === 'selling_price_group_id' ? errorField.message : null}
          />
        </div>

        <div className="md:col-span-2">
          <Label variant="shadcn" htmlFor="cm-desconto-boleto" className={rotulo}>
            Desconto no boleto pago até o vencimento
          </Label>
          <Input
            variant="cowork"
            id="cm-desconto-boleto"
            value={descontoBoleto}
            placeholder="0"
            disabled={disabled}
            inputMode="decimal"
            onChange={(e) => {
              const prev = descontoBoleto;
              const v = e.target.value.replace(/[^\d,.]/g, '');
              setDescontoBoleto(v);
              scheduleAutosave('boleto_desconto_pontualidade_pct', toPctOrNull(v), toPctOrNull(prev));
            }}
            onBlur={(e) => {
              const field = 'boleto_desconto_pontualidade_pct';
              if (debounceTimersRef.current[field]) {
                clearTimeout(debounceTimersRef.current[field]);
                delete debounceTimersRef.current[field];
              }
              performSave(field, toPctOrNull(e.target.value), previousValuesRef.current[field]);
            }}
          />
          <FieldStatus
            hint="%, vazio = sem desconto"
            saving={savingField === 'boleto_desconto_pontualidade_pct'}
            saved={savedField === 'boleto_desconto_pontualidade_pct'}
            backendError={
              errorField?.field === 'boleto_desconto_pontualidade_pct' ? errorField.message : null
            }
          />
        </div>

        <div className="md:col-span-2">
          <Label variant="shadcn" htmlFor="cm-sinal" className={rotulo}>
            Sinal mínimo para liberar a produção
          </Label>
          <Input
            variant="cowork"
            id="cm-sinal"
            value={sinal}
            placeholder="o da empresa"
            disabled={disabled}
            inputMode="decimal"
            onChange={(e) => {
              const prev = sinal;
              const v = e.target.value.replace(/[^\d,.]/g, '');
              setSinal(v);
              scheduleAutosave('sinal_minimo_pct', toPctOrNull(v), toPctOrNull(prev));
            }}
            onBlur={(e) => {
              const field = 'sinal_minimo_pct';
              if (debounceTimersRef.current[field]) {
                clearTimeout(debounceTimersRef.current[field]);
                delete debounceTimersRef.current[field];
              }
              performSave(field, toPctOrNull(e.target.value), previousValuesRef.current[field]);
            }}
          />
          <FieldStatus
            hint="%, vazio = o da empresa, 0 = sem sinal"
            saving={savingField === 'sinal_minimo_pct'}
            saved={savedField === 'sinal_minimo_pct'}
            backendError={errorField?.field === 'sinal_minimo_pct' ? errorField.message : null}
          />
        </div>

        <div className="md:col-span-2">
          <Label variant="shadcn" htmlFor="cm-mensagem-venda" className={rotulo}>
            Mensagem para a venda
          </Label>
          <Textarea
            id="cm-mensagem-venda"
            value={mensagemVenda}
            placeholder="Ex.: cliente paga só com boleto · conferir limite antes de faturar…"
            disabled={disabled}
            rows={3}
            onChange={(e) => {
              const prev = mensagemVenda;
              const v = e.target.value;
              setMensagemVenda(v);
              scheduleAutosave('mensagem_venda', v, prev);
            }}
            onBlur={(e) => handleBlurText('mensagem_venda', e.target.value)}
          />
          <FieldStatus
            hint="Aparece como alerta ao vendedor no PDV, antes de fechar a venda"
            saving={savingField === 'mensagem_venda'}
            saved={savedField === 'mensagem_venda'}
            backendError={errorField?.field === 'mensagem_venda' ? errorField.message : null}
          />
        </div>

        <div className="md:col-span-2">
          <Label variant="shadcn" htmlFor="cm-obs" className={rotulo}>
            Observações comerciais
          </Label>
          <Textarea
            id="cm-obs"
            value={obs}
            placeholder="Particularidades de negociação, condições especiais…"
            disabled={disabled}
            rows={3}
            onChange={(e) => {
              const prev = obs;
              const v = e.target.value;
              setObs(v);
              scheduleAutosave('obs_comercial', v, prev);
            }}
            onBlur={(e) => handleBlurText('obs_comercial', e.target.value)}
          />
          <FieldStatus
            saving={savingField === 'obs_comercial'}
            saved={savedField === 'obs_comercial'}
            backendError={errorField?.field === 'obs_comercial' ? errorField.message : null}
          />
        </div>
      </Grid>
    </div>
  );
}

interface FieldStatusProps {
  /** Dica do campo (`.cd-f-h` do protótipo) — some quando há erro ou estado de salvamento. */
  hint?: string | null;
  saving?: boolean;
  saved?: boolean;
  backendError?: string | null;
}

function FieldStatus({ hint, saving, saved, backendError }: FieldStatusProps) {
  if (backendError) {
    return (
      <p className="mt-1 inline-flex items-center gap-1 text-xs text-destructive" role="alert">
        <AlertCircle size={11} aria-hidden /> {backendError}
      </p>
    );
  }
  if (saving) {
    return (
      <p className="mt-1 inline-flex items-center gap-1 text-xs text-muted-foreground" aria-live="polite">
        <Loader2 size={11} className="animate-spin" aria-hidden /> Salvando…
      </p>
    );
  }
  if (saved) {
    return (
      <p className="mt-1 inline-flex items-center gap-1 text-xs text-success-fg" aria-live="polite">
        <CheckCircle2 size={11} aria-hidden /> Salvo
      </p>
    );
  }
  if (hint) {
    return <p className="mt-1 text-[10.5px] leading-normal text-[var(--text-dim)]">{hint}</p>;
  }
  return null;
}

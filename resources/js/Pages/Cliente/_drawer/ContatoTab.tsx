// Wave C-FE — ContatoTab.tsx
//
// Tab 2 do drawer 760px Cliente. tel/tel2/email/site/canal preferido.
// Refs: ADR 0179 · Charter Index.charter.md v3 · HANDOFF_CLIENTES.md §2.2
// Cowork blueprint: prototipo-ui/cowork/Wagner/legado/clientes/clientes-drawer.jsx (MORTO 2026-08-13 — sem fonte no repo)::SectionContato
//
// Contrato:
//   PATCH /cliente/{id}/contato  body: { tel, tel2, email, site, canal }
//
// Pegadinhas:
//  - Autosave on blur (debounce 800ms) + optimistic UI + rollback 4xx/5xx
//  - Telefone máscara (00) 0 0000-0000 (canon `maskTel` em br-mask.ts)
//  - Email regex inline + erro UX-only — backend revalida
//  - Canal preferido: lista com 4 valores (whatsapp/email/telefone/presencial) — até 2026-12-02 era radio

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Loader2, AlertCircle, CheckCircle2 } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid } from '@/Components/layout';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { maskTel } from '@/Lib/br-mask';
import { validateEmail } from '@/Lib/br-validate';

export interface ContactInfo {
  id: number;
  tel?: string | null;
  tel2?: string | null;
  // Onda 1 PR B' (Daniela @ Martinho) — 3º telefone via coluna UPOS legacy.
  alternate_number?: string | null;
  mobile?: string | null;
  landline?: string | null;
  email?: string | null;
  // Onda 1 PR B' — emails diferenciados (comercial / NF-e).
  email_billing?: string | null;
  email_nfe?: string | null;
  site?: string | null;
  canal?: 'whatsapp' | 'email' | 'telefone' | 'presencial' | null;
  // US-RB-059 — por onde a cobrança (boleto, Pix, lembretes) chega. null = os dois.
  canal_cobranca?: 'whatsapp' | 'email' | 'ambos' | null;
  // UC-CRMCAM-12 — o que o cliente aceita receber de campanha, lembrete e aviso. null = tudo.
  recebe?: RecebeValue | null;
}

type RecebeValue = 'tudo' | 'sem_whatsapp' | 'sem_email' | 'nada';

export interface ContatoTabProps {
  contact: ContactInfo;
  onSaved?: (field: string, value: unknown) => void;
  disabled?: boolean;
}

type CanalValue = 'whatsapp' | 'email' | 'telefone' | 'presencial';

const DEBOUNCE_MS = 800;

const CANAIS: Array<{ value: CanalValue; label: string }> = [
  { value: 'whatsapp', label: 'WhatsApp' },
  { value: 'email', label: 'E-mail' },
  { value: 'telefone', label: 'Telefone' },
  { value: 'presencial', label: 'Presencial' },
];

type CanalCobrancaValue = 'ambos' | 'whatsapp' | 'email';

// US-RB-059 — quem lê é a régua e o envio ao emitir (`CanaisDeCobranca`, Financeiro).
const CANAIS_COBRANCA: Array<{ value: CanalCobrancaValue; label: string }> = [
  { value: 'ambos', label: 'WhatsApp e e-mail' },
  { value: 'whatsapp', label: 'Só WhatsApp' },
  { value: 'email', label: 'Só e-mail' },
];

// UC-CRMCAM-12 — quem lê: campanha, lembrete e aviso (`contacts.whatsapp_consent` e `email_consent`).
const RECEBE: Array<{ value: RecebeValue; label: string }> = [
  { value: 'tudo', label: 'Pode receber' },
  { value: 'sem_whatsapp', label: 'Não quer WhatsApp nem SMS' },
  { value: 'sem_email', label: 'Não quer e-mail' },
  { value: 'nada', label: 'Não quer receber nada' },
];

function getCsrfToken(): string {
  return (
    (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? ''
  );
}

// Onda 1 PR B' 2026-05-26 — Extraído pra constante única (atende UI Lint ratchet).
// Evita 3 ocorrências literais idênticas (email/email_billing/email_nfe).
const INVALID_INPUT_CLASS = 'border-destructive focus-visible:ring-destructive';

export default function ContatoTab({ contact, onSaved, disabled = false }: ContatoTabProps) {
  // Resolve tel inicial: prioriza `tel` (nova coluna Wave B), fallback pra mobile/landline UPOS legacy
  const initialTel = contact.tel ?? contact.mobile ?? contact.landline ?? '';
  const [tel, setTel] = useState<string>(maskTel(initialTel));
  const [tel2, setTel2] = useState<string>(maskTel(contact.tel2 ?? ''));
  // Onda 1 PR B' — 3º telefone (alternate_number UPOS legacy).
  const [tel3, setTel3] = useState<string>(maskTel(contact.alternate_number ?? ''));
  const [email, setEmail] = useState<string>(contact.email ?? '');
  // Onda 1 PR B' — emails diferenciados.
  const [emailBilling, setEmailBilling] = useState<string>(contact.email_billing ?? '');
  const [emailNfe, setEmailNfe] = useState<string>(contact.email_nfe ?? '');
  const [site, setSite] = useState<string>(contact.site ?? '');
  const [canal, setCanal] = useState<CanalValue | ''>((contact.canal as CanalValue) ?? '');
  const [canalCobranca, setCanalCobranca] = useState<CanalCobrancaValue>(contact.canal_cobranca ?? 'ambos');
  const [recebe, setRecebe] = useState<RecebeValue>(contact.recebe ?? 'tudo');

  const [savingField, setSavingField] = useState<string | null>(null);
  const [savedField, setSavedField] = useState<string | null>(null);
  const [errorField, setErrorField] = useState<{ field: string; message: string } | null>(null);

  const debounceTimersRef = useRef<Record<string, ReturnType<typeof setTimeout>>>({});
  const previousValuesRef = useRef<Record<string, unknown>>({});
  // Campos de e-mail em que a pessoa já digitou neste contato. O aviso "Formato de e-mail
  // inválido" só aparece depois disso: há cadastros migrados com dois endereços separados por
  // "; " e a aba abria acusando erro sem ninguém ter digitado (medição 2026-11-25, A-14). O valor
  // inválido continua sem ser gravado (o `handleBlur` segue barrando).
  const [tocados, setTocados] = useState<Set<string>>(() => new Set());
  const tocar = useCallback((campo: string) => {
    setTocados((prev) => (prev.has(campo) ? prev : new Set(prev).add(campo)));
  }, []);

  useEffect(() => {
    const t = contact.tel ?? contact.mobile ?? contact.landline ?? '';
    setTel(maskTel(t));
    setTel2(maskTel(contact.tel2 ?? ''));
    setTel3(maskTel(contact.alternate_number ?? ''));
    setEmail(contact.email ?? '');
    setEmailBilling(contact.email_billing ?? '');
    setEmailNfe(contact.email_nfe ?? '');
    setSite(contact.site ?? '');
    setCanal((contact.canal as CanalValue) ?? '');
    setCanalCobranca(contact.canal_cobranca ?? 'ambos');
    setRecebe(contact.recebe ?? 'tudo');
    setErrorField(null);
    setSavedField(null);
    setTocados(new Set());
  }, [contact.id]);

  // ── Validação inline ─────────────────────────────────────────────────
  const emailError = useMemo<string | null>(() => {
    const v = validateEmail(email);
    if (v === false) return 'Formato de e-mail inválido.';
    return null;
  }, [email]);

  // Onda 1 PR B' — validação dos 2 emails extras (mesma regra).
  const emailBillingError = useMemo<string | null>(() => {
    if (!emailBilling) return null;
    return validateEmail(emailBilling) === false ? 'Formato de e-mail inválido.' : null;
  }, [emailBilling]);

  const emailNfeError = useMemo<string | null>(() => {
    if (!emailNfe) return null;
    return validateEmail(emailNfe) === false ? 'Formato de e-mail inválido.' : null;
  }, [emailNfe]);

  // ── Autosave debounced ───────────────────────────────────────────────
  const rollbackField = useCallback((field: string, prev: unknown) => {
    if (field === 'tel') setTel((prev as string) ?? '');
    else if (field === 'tel2') setTel2((prev as string) ?? '');
    else if (field === 'alternate_number') setTel3((prev as string) ?? '');
    else if (field === 'email') setEmail((prev as string) ?? '');
    else if (field === 'email_billing') setEmailBilling((prev as string) ?? '');
    else if (field === 'email_nfe') setEmailNfe((prev as string) ?? '');
    else if (field === 'site') setSite((prev as string) ?? '');
    else if (field === 'canal') setCanal((prev as CanalValue | '') ?? '');
    else if (field === 'canal_cobranca') setCanalCobranca((prev as CanalCobrancaValue) ?? 'ambos');
    else if (field === 'recebe') setRecebe((prev as RecebeValue) ?? 'tudo');
  }, []);

  const performSave = useCallback(
    async (field: string, value: unknown, prev: unknown) => {
      if (disabled) return;
      setSavingField(field);
      setErrorField(null);

      try {
        const r = await fetch(`/cliente/${contact.id}/contato`, {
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
           
          console.error(`[ContatoTab] autosave ${field} falhou`, { status: r.status });
          return;
        }
        setSavedField(field);
        setTimeout(() => setSavedField((c) => (c === field ? null : c)), 1800);
        onSaved?.(field, value);
      } catch (err) {
        rollbackField(field, prev);
        setErrorField({ field, message: 'Falha de rede. Tente de novo.' });
         
        console.error(`[ContatoTab] autosave ${field} network`, err);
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

  const handleBlur = useCallback(
    (field: string, value: unknown) => {
      if (field === 'email' && emailError) return;
      if (field === 'email_billing' && emailBillingError) return;
      if (field === 'email_nfe' && emailNfeError) return;
      const prev = previousValuesRef.current[field];
      if (debounceTimersRef.current[field]) {
        clearTimeout(debounceTimersRef.current[field]);
        delete debounceTimersRef.current[field];
      }
      performSave(field, value, prev);
    },
    [emailError, emailBillingError, emailNfeError, performSave]
  );

  const handleCanalChange = useCallback(
    (v: CanalValue) => {
      const prev = canal;
      if (prev === v) return;
      setCanal(v);
      performSave('canal', v, prev);
    },
    [canal, performSave]
  );

  const handleCanalCobrancaChange = useCallback(
    (v: CanalCobrancaValue) => {
      const prev = canalCobranca;
      if (prev === v) return;
      setCanalCobranca(v);
      performSave('canal_cobranca', v, prev);
    },
    [canalCobranca, performSave]
  );

  const handleRecebeChange = useCallback(
    (v: RecebeValue) => {
      const prev = recebe;
      if (prev === v) return;
      setRecebe(v);
      performSave('recebe', v, prev);
    },
    [recebe, performSave]
  );

  const emailErrorVisivel = tocados.has('email') ? emailError : null;
  const emailBillingErrorVisivel = tocados.has('email_billing') ? emailBillingError : null;
  const emailNfeErrorVisivel = tocados.has('email_nfe') ? emailNfeError : null;

  // G-07/G-11 (2026-12-02) — forma do protótipo `cliente-drawer760.jsx` (CdContato): grade de
  // 2 colunas com 12px, telefones primeiro, "Canal preferido" como lista logo depois, e-mails e
  // Site por último; rótulo em caixa alta 10.5px e a dica embaixo do campo (`.cd-f-l`/`.cd-f-h`).
  // O WhatsApp do protótipo fica de fora: não há coluna própria (G-10, decisão do [W]).
  const rotulo = 'mb-1 text-[10.5px] font-normal uppercase tracking-[.06em] leading-normal text-[var(--text-dim)]';

  return (
    <div className="space-y-[14px]">
      <Grid gap={3} className="md:grid-cols-2">
        <div>
          <Label variant="shadcn" htmlFor="ct-tel" className={rotulo}>
            Telefone principal
          </Label>
          <Input
            variant="cowork"
            id="ct-tel"
            value={tel}
            placeholder="(00) 0 0000-0000"
            disabled={disabled}
            inputMode="tel"
            onChange={(e) => {
              const prev = tel;
              const v = maskTel(e.target.value);
              setTel(v);
              scheduleAutosave('tel', v, prev);
            }}
            onBlur={(e) => handleBlur('tel', e.target.value)}
          />
          <FieldStatus
            saving={savingField === 'tel'}
            saved={savedField === 'tel'}
            backendError={errorField?.field === 'tel' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="ct-tel2" className={rotulo}>
            Telefone alternativo
          </Label>
          <Input
            variant="cowork"
            id="ct-tel2"
            value={tel2}
            placeholder="(00) 0 0000-0000"
            disabled={disabled}
            inputMode="tel"
            onChange={(e) => {
              const prev = tel2;
              const v = maskTel(e.target.value);
              setTel2(v);
              scheduleAutosave('tel2', v, prev);
            }}
            onBlur={(e) => handleBlur('tel2', e.target.value)}
          />
          <FieldStatus
            hint="opcional"
            saving={savingField === 'tel2'}
            saved={savedField === 'tel2'}
            backendError={errorField?.field === 'tel2' ? errorField.message : null}
          />
        </div>

        {/* Onda 1 PR B' (Daniela @ Martinho) — 3º telefone via coluna UPOS legacy `alternate_number`. */}
        <div>
          <Label variant="shadcn" htmlFor="ct-tel3" className={rotulo}>
            Telefone 3
          </Label>
          <Input
            variant="cowork"
            id="ct-tel3"
            value={tel3}
            placeholder="(00) 0 0000-0000"
            disabled={disabled}
            inputMode="tel"
            onChange={(e) => {
              const prev = tel3;
              const v = maskTel(e.target.value);
              setTel3(v);
              scheduleAutosave('alternate_number', v, prev);
            }}
            onBlur={(e) => handleBlur('alternate_number', e.target.value)}
          />
          <FieldStatus
            hint="opcional · recados"
            saving={savingField === 'alternate_number'}
            saved={savedField === 'alternate_number'}
            backendError={errorField?.field === 'alternate_number' ? errorField.message : null}
          />
        </div>

        {/* G-11 — Canal preferido em lista, logo depois dos telefones */}
        <div>
          <Label variant="shadcn" htmlFor="ct-canal" className={rotulo}>
            Canal preferido
          </Label>
          <Select
            value={canal || undefined}
            onValueChange={(v) => handleCanalChange(v as CanalValue)}
            disabled={disabled}
          >
            <SelectTrigger id="ct-canal" variant="cowork" className="w-full">
              <SelectValue placeholder="Selecionar canal" />
            </SelectTrigger>
            <SelectContent>
              {CANAIS.map((opt) => (
                <SelectItem key={opt.value} value={opt.value}>
                  {opt.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldStatus
            saving={savingField === 'canal'}
            saved={savedField === 'canal'}
            backendError={errorField?.field === 'canal' ? errorField.message : null}
          />
        </div>

        {/* US-RB-059 — por onde vão boleto, Pix e lembretes; a régua cai pro e-mail se o WhatsApp não sair */}
        <div>
          <Label variant="shadcn" htmlFor="ct-canal-cobranca" className={rotulo}>
            Cobrança por
          </Label>
          <Select
            value={canalCobranca}
            onValueChange={(v) => handleCanalCobrancaChange(v as CanalCobrancaValue)}
            disabled={disabled}
          >
            <SelectTrigger id="ct-canal-cobranca" variant="cowork" className="w-full">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {CANAIS_COBRANCA.map((opt) => (
                <SelectItem key={opt.value} value={opt.value}>
                  {opt.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldStatus
            hint="boleto, Pix e lembretes · se o WhatsApp não sair, vai o e-mail"
            saving={savingField === 'canal_cobranca'}
            saved={savedField === 'canal_cobranca'}
            backendError={errorField?.field === 'canal_cobranca' ? errorField.message : null}
          />
        </div>

        {/* UC-CRMCAM-12 — o pedido de não receber é gravado aqui e vale para campanha, lembrete e aviso */}
        <div>
          <Label variant="shadcn" htmlFor="ct-recebe" className={rotulo}>
            Campanhas e avisos
          </Label>
          <Select value={recebe} onValueChange={(v) => handleRecebeChange(v as RecebeValue)} disabled={disabled}>
            <SelectTrigger id="ct-recebe" variant="cowork" className="w-full">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {RECEBE.map((opt) => (
                <SelectItem key={opt.value} value={opt.value}>
                  {opt.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <FieldStatus
            hint="se o cliente pediu para não receber, marque aqui"
            saving={savingField === 'recebe'}
            saved={savedField === 'recebe'}
            backendError={errorField?.field === 'recebe' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="ct-email" className={rotulo}>
            E-mail
          </Label>
          <Input
            variant="cowork"
            id="ct-email"
            type="email"
            value={email}
            placeholder="contato@exemplo.com.br"
            disabled={disabled}
            aria-invalid={!!emailErrorVisivel}
            aria-describedby={emailErrorVisivel ? 'ct-email-error' : undefined}
            onChange={(e) => {
              const prev = email;
              const v = e.target.value;
              setEmail(v);
              tocar('email');
              scheduleAutosave('email', v, prev);
            }}
            onBlur={(e) => handleBlur('email', e.target.value)}
            className={emailErrorVisivel ? INVALID_INPUT_CLASS : ''}
          />
          <FieldStatus
            error={emailErrorVisivel}
            errorId="ct-email-error"
            saving={savingField === 'email'}
            saved={savedField === 'email'}
            backendError={errorField?.field === 'email' ? errorField.message : null}
          />
        </div>

        {/* Onda 1 PR B' (Daniela @ Martinho) — E-mails diferenciados.
            Migration 2026_05_26_140000_add_emails_extras_to_contacts. */}
        <div>
          <Label variant="shadcn" htmlFor="ct-email-billing" className={rotulo}>
            E-mail comercial
          </Label>
          <Input
            variant="cowork"
            id="ct-email-billing"
            type="email"
            value={emailBilling}
            placeholder="comercial@exemplo.com.br"
            disabled={disabled}
            aria-invalid={!!emailBillingErrorVisivel}
            aria-describedby={emailBillingErrorVisivel ? 'ct-email-billing-error' : undefined}
            onChange={(e) => {
              const prev = emailBilling;
              const v = e.target.value;
              setEmailBilling(v);
              tocar('email_billing');
              scheduleAutosave('email_billing', v, prev);
            }}
            onBlur={(e) => handleBlur('email_billing', e.target.value)}
            className={emailBillingErrorVisivel ? INVALID_INPUT_CLASS : ''}
          />
          <FieldStatus
            hint="opcional · vendedor"
            error={emailBillingErrorVisivel}
            errorId="ct-email-billing-error"
            saving={savingField === 'email_billing'}
            saved={savedField === 'email_billing'}
            backendError={errorField?.field === 'email_billing' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="ct-email-nfe" className={rotulo}>
            E-mail NF-e
          </Label>
          <Input
            variant="cowork"
            id="ct-email-nfe"
            type="email"
            value={emailNfe}
            placeholder="contador@exemplo.com.br"
            disabled={disabled}
            aria-invalid={!!emailNfeErrorVisivel}
            aria-describedby={emailNfeErrorVisivel ? 'ct-email-nfe-error' : undefined}
            onChange={(e) => {
              const prev = emailNfe;
              const v = e.target.value;
              setEmailNfe(v);
              tocar('email_nfe');
              scheduleAutosave('email_nfe', v, prev);
            }}
            onBlur={(e) => handleBlur('email_nfe', e.target.value)}
            className={emailNfeErrorVisivel ? INVALID_INPUT_CLASS : ''}
          />
          <FieldStatus
            hint="opcional · contador"
            error={emailNfeErrorVisivel}
            errorId="ct-email-nfe-error"
            saving={savingField === 'email_nfe'}
            saved={savedField === 'email_nfe'}
            backendError={errorField?.field === 'email_nfe' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="ct-site" className={rotulo}>
            Site
          </Label>
          <Input
            variant="cowork"
            id="ct-site"
            type="url"
            value={site}
            placeholder="exemplo.com.br"
            disabled={disabled}
            onChange={(e) => {
              const prev = site;
              const v = e.target.value;
              setSite(v);
              scheduleAutosave('site', v, prev);
            }}
            onBlur={(e) => handleBlur('site', e.target.value)}
          />
          <FieldStatus
            saving={savingField === 'site'}
            saved={savedField === 'site'}
            backendError={errorField?.field === 'site' ? errorField.message : null}
          />
        </div>
      </Grid>
    </div>
  );
}

interface FieldStatusProps {
  /** Dica do campo (`.cd-f-h` do protótipo) — some quando há erro ou estado de salvamento. */
  hint?: string | null;
  error?: string | null;
  errorId?: string;
  saving?: boolean;
  saved?: boolean;
  backendError?: string | null;
}

function FieldStatus({ hint, error, errorId, saving, saved, backendError }: FieldStatusProps) {
  if (error) {
    return (
      <p id={errorId} className="mt-1 inline-flex items-center gap-1 text-xs text-destructive" role="alert">
        <AlertCircle size={11} aria-hidden /> {error}
      </p>
    );
  }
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

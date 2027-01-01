// Wave C-FE — EnderecoTab.tsx
//
// Tab 3 do drawer 760px Cliente. CEP + ViaCEP autopreenche + endereço completo.
// Refs: ADR 0179 · Charter Index.charter.md v3 · HANDOFF_CLIENTES.md §2.3
// Cowork blueprint: prototipo-ui/cowork/Wagner/legado/clientes/clientes-drawer.jsx (MORTO 2026-08-13 — sem fonte no repo)::SectionEndereco
//
// Contrato:
//   PATCH /cliente/{id}/endereco
//     body canon: { zip_code, address_line_1, address_line_2, numero, neighborhood, city, state }
//   GET   /cliente/lookup/cep/{cep} → { logradouro, bairro, cidade, uf } (PT-BR ViaCEP)
//
// Bug fix 2026-05-22 — naming canon:
//   - Antes: body usava PT-BR (cep/endereco/numero/complemento/bairro/cidade/uf).
//     Backend valida só canon EN (whitelist), descartava tudo silenciosamente.
//     Autosave mostrava "Salvo" mas nada persistia no DB.
//   - Agora: state + PATCH body usam canon do schema. Labels visuais PT-BR
//     preservados (UX BR não muda).
//   - `numero` BR canon restaurado pela migration 2026_05_22_120000_add_numero_to_contacts
//     (regressão UPOS 6.7 — mesma situação de ADR 0178 pros campos fiscais).
//
// Pegadinhas:
//  - Autosave on blur (debounce 800ms) + optimistic UI + rollback 4xx/5xx
//  - "Buscar CEP" é loader inline (anti-padrão T-AP-15 modal aninhado)
//  - ViaCEP server-side proxy obrigatório (ADR 0179 — biz=4 Larissa rate limit)
//  - UF: select 27 valores oficiais BR

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Loader2, Search, CheckCircle2, AlertCircle, MapPin, Pencil } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import EnderecosEntregaList from './EnderecosEntregaList';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Grid, Inline } from '@/Components/layout';
import { EstadoSelect } from '../_form/EstadoSelect';
import { foraDoBrasil } from '../_form/estados';
import { maskCEP, onlyDigits } from '@/Lib/br-mask';
import { validateCEP } from '@/Lib/br-validate';

export interface ContactInfo {
  id: number;
  // Canon UPOS (preferido — vem do backend autosave response).
  zip_code?: string | null;
  address_line_1?: string | null;
  address_line_2?: string | null;
  numero?: string | null;
  neighborhood?: string | null;
  city?: string | null;
  state?: string | null;
  country?: string | null;
  // Endereço de entrega (shipping_address) — opcional, texto livre.
  shipping_address?: string | null;
  // Aliases PT-BR (legado — listagem em /cliente emite assim hoje).
  cep?: string | null;
  endereco?: string | null;
  complemento?: string | null;
  bairro?: string | null;
  cidade?: string | null;
  uf?: string | null;
}

export interface EnderecoTabProps {
  contact: ContactInfo;
  onSaved?: (field: string, value: unknown) => void;
  /**
   * Wagner 2026-05-27 — chamado apos lookup CEP persistir campos novos no
   * banco. Pai (ClienteSheet) atualiza `draftContact` ou row no parent state
   * DIRETAMENTE pra evitar cache stale Inertia (rows.find retornaria snapshot
   * pre-lookup). Padrao alinhado ao `IdentificacaoTab.onContactUpdated`.
   *
   * Sintoma sem este callback: user clica Buscar CEP → 5 PATCHes 200 OK →
   * fecha drawer → reabre → campos voltam aos VELHOS (rows nao atualizou).
   */
  onContactUpdated?: (patched: Record<string, unknown>) => void;
  disabled?: boolean;
  /** Campo que falta para a nota sair (vem do botão da recusa): abre o cartão já editando, com ele em foco (UC-CIDX-57). */
  focar?: CampoDoEndereco | null;
}

/** Os valores de `?campo=` e o fim do id de cada campo (`ed-bairro`). O servidor manda os mesmos (`ClienteDaNfe::campo`). */
export const CAMPOS_DO_ENDERECO = ['endereco', 'numero', 'bairro', 'cidade', 'uf', 'cep'] as const;
export type CampoDoEndereco = (typeof CAMPOS_DO_ENDERECO)[number];

// Os campos que são da rua: trocada a rua, o que não foi escrito de novo deixa de valer (`EnderecoDoContato::gravar`).
const CAMPOS_DA_RUA = ['numero', 'neighborhood', 'zip_code'] as const;
type CampoDaRua = (typeof CAMPOS_DA_RUA)[number];
const ehDaRua = (field: string): field is CampoDaRua => (CAMPOS_DA_RUA as readonly string[]).includes(field);

type CepLookupState = 'idle' | 'loading' | 'ok' | 'error';

const DEBOUNCE_MS = 800;

function getCsrfToken(): string {
  return (
    (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? ''
  );
}

export default function EnderecoTab({ contact, onSaved, onContactUpdated, disabled = false, focar = null }: EnderecoTabProps) {
  // Inicialização — preferir canon UPOS, fallback PT-BR legado pra graceful com
  // a listagem (Index.tsx ainda emite cidade/uf PT-BR no payload da tabela).
  const [zipCode, setZipCode] = useState<string>(maskCEP(contact.zip_code ?? contact.cep ?? ''));
  const [addressLine1, setAddressLine1] = useState<string>(contact.address_line_1 ?? contact.endereco ?? '');
  const [numero, setNumero] = useState<string>(contact.numero ?? '');
  const [addressLine2, setAddressLine2] = useState<string>(contact.address_line_2 ?? contact.complemento ?? '');
  const [neighborhood, setNeighborhood] = useState<string>(contact.neighborhood ?? contact.bairro ?? '');
  const [city, setCity] = useState<string>(contact.city ?? contact.cidade ?? '');
  const [stateUf, setStateUf] = useState<string>(contact.state ?? contact.uf ?? '');

  const [savingField, setSavingField] = useState<string | null>(null);
  const [savedField, setSavedField] = useState<string | null>(null);
  const [errorField, setErrorField] = useState<{ field: string; message: string } | null>(null);
  const [cepLookup, setCepLookup] = useState<CepLookupState>('idle');
  const [cepLookupMsg, setCepLookupMsg] = useState<string | null>(null);
  const [editandoPrincipal, setEditandoPrincipal] = useState<boolean>(
    focar !== null || !(contact.address_line_1 ?? contact.endereco ?? contact.city ?? contact.cidade ?? contact.zip_code ?? contact.cep),
  );

  const debounceTimersRef = useRef<Record<string, ReturnType<typeof setTimeout>>>({});
  const previousValuesRef = useRef<Record<string, unknown>>({});
  // Número, bairro e CEP que a pessoa escreveu (ou o Buscar CEP trouxe) nesta ficha: vão junto quando a rua muda.
  const escritosRef = useRef<Partial<Record<CampoDaRua, string>>>({});

  useEffect(() => {
    // Fix Wagner 2026-05-27 — deps reduzidas pra `[contact.id]` APENAS
    // (alinha com ContatoTab/IdentificacaoTab/ComercialTab). Antes deps expandidas
    // `[contact.zip_code, contact.address_line_1, ...]` disparavam re-sync toda vez
    // que o parent recebia update do `contact` (router.reload, onContactUpdated)
    // → sobrescrevia state local que o user tinha digitado em outra aba e voltado
    // ("trocou as outras abas apaga tudo"). Agora useEffect só roda na mount
    // inicial (drawer abre) ou se drawer abrir cliente diferente.
    //
    // Trade-off: pós CNPJ lookup, o EnderecoTab NÃO auto-atualiza state local
    // (user precisa ver via key remount controlado pelo pai via `key={enderecoVersion}`
    // em ClienteSheet — disparado por onCnpjEnderecoPersisted).
    setZipCode(maskCEP((contact.zip_code ?? contact.cep ?? '') as string));
    setAddressLine1((contact.address_line_1 ?? contact.endereco ?? '') as string);
    setNumero((contact.numero ?? '') as string);
    setAddressLine2((contact.address_line_2 ?? contact.complemento ?? '') as string);
    setNeighborhood((contact.neighborhood ?? contact.bairro ?? '') as string);
    setCity((contact.city ?? contact.cidade ?? '') as string);
    setStateUf((contact.state ?? contact.uf ?? '') as string);
    setErrorField(null);
    setSavedField(null);
    setCepLookup('idle');
    setCepLookupMsg(null);
    escritosRef.current = {};
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [contact.id]);

  // Depois do foco que a própria gaveta põe ao abrir, senão ela o toma de volta.
  useEffect(() => {
    if (!focar) return;
    const t = setTimeout(() => {
      const campo = document.getElementById(`ed-${focar}`);
      campo?.scrollIntoView?.({ block: 'center' });
      campo?.focus();
    }, 150);
    return () => clearTimeout(t);
  }, [focar, contact.id]);

  const cepError = useMemo<string | null>(() => {
    const v = validateCEP(zipCode);
    if (v === false) return 'CEP precisa ter 8 dígitos.';
    return null;
  }, [zipCode]);

  // Field key = nome canon do schema (zip_code, address_line_1, ...).
  // Setter por field pra rollback em caso de 4xx/5xx.
  const rollbackField = useCallback((field: string, prev: unknown) => {
    const s = (prev as string) ?? '';
    if (field === 'zip_code') setZipCode(s);
    else if (field === 'address_line_1') setAddressLine1(s);
    else if (field === 'address_line_2') setAddressLine2(s);
    else if (field === 'numero') setNumero(s);
    else if (field === 'neighborhood') setNeighborhood(s);
    else if (field === 'city') setCity(s);
    else if (field === 'state') setStateUf(s);
  }, []);

  const performSave = useCallback(
    async (field: string, value: unknown, prev: unknown) => {
      if (disabled) return;
      setSavingField(field);
      setErrorField(null);
      const { zip_code: cepEscrito, ...escritos } = escritosRef.current;
      const junto = field !== 'address_line_1' ? {} : { ...escritos, ...(cepEscrito !== undefined && validateCEP(cepEscrito) !== false ? { zip_code: cepEscrito } : {}) };
      try {
        const r = await fetch(`/cliente/${contact.id}/endereco`, {
          method: 'PATCH',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': getCsrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify({ [field]: value, ...junto }),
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
           
          console.error(`[EnderecoTab] autosave ${field} falhou`, { status: r.status });
          return;
        }
        if (field === 'address_line_1') {
          // O que era da rua antiga sai da tela como saiu da nota, para a pessoa ver o que falta preencher.
          const salvo = ((await r.json().catch(() => null)) as { contact?: Record<string, unknown> } | null)?.contact;
          const mudou: Record<string, unknown> = {};
          for (const c of CAMPOS_DA_RUA) {
            if (!salvo || !(c in salvo) || c in escritosRef.current) continue;
            mudou[c] = salvo[c] ?? '';
            rollbackField(c, c === 'zip_code' ? maskCEP(String(mudou[c])) : mudou[c]);
          }
          if (Object.keys(mudou).length > 0) onContactUpdated?.({ address_line_1: value, ...mudou });
        }
        setSavedField(field);
        setTimeout(() => setSavedField((c) => (c === field ? null : c)), 1800);
        onSaved?.(field, value);
      } catch (err) {
        rollbackField(field, prev);
        setErrorField({ field, message: 'Falha de rede. Tente de novo.' });
         
        console.error(`[EnderecoTab] autosave ${field} network`, err);
      } finally {
        setSavingField((c) => (c === field ? null : c));
      }
    },
    [contact.id, disabled, onSaved, onContactUpdated, rollbackField]
  );

  const scheduleAutosave = useCallback(
    (field: string, value: unknown, prev: unknown) => {
      if (debounceTimersRef.current[field]) clearTimeout(debounceTimersRef.current[field]);
      previousValuesRef.current[field] = prev;
      if (ehDaRua(field)) escritosRef.current[field] = String(value ?? '');
      // Rua vazia no meio da digitação ainda não é rua apagada: só grava ao sair do campo.
      if (field === 'address_line_1' && String(value ?? '').trim() === '') return;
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
      if (field === 'zip_code' && cepError) return;
      const prev = previousValuesRef.current[field];
      if (debounceTimersRef.current[field]) {
        clearTimeout(debounceTimersRef.current[field]);
        delete debounceTimersRef.current[field];
      }
      performSave(field, value, prev);
    },
    [cepError, performSave]
  );

  // ── Lookup CEP — loader inline ───────────────────────────────────────
  const handleCepLookup = useCallback(async () => {
    const digits = onlyDigits(zipCode);
    if (digits.length !== 8) return;
    setCepLookup('loading');
    setCepLookupMsg(null);
    try {
      const r = await fetch(`/cliente/lookup/cep/${digits}`, {
        method: 'GET',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': getCsrfToken() },
      });
      if (!r.ok) {
        setCepLookup('error');
        setCepLookupMsg(r.status === 404 ? 'CEP não encontrado.' : `Erro ${r.status}.`);
        return;
      }
      const json = await r.json();
      // ViaCEP retorna PT-BR (logradouro/complemento/bairro/cidade/uf).
      // Mapeamos pra canon do schema (PR #1422). A faixa da rua ("até 477/478")
      // o servidor já tira do `complemento` (FaixaDoCep): só chega o de verdade.
      const novoLogr = (json?.logradouro as string) ?? '';
      const novoComplemento = (json?.complemento as string) ?? '';
      const novoBairro = (json?.bairro as string) ?? '';
      const novaCidade = (json?.cidade as string) ?? '';
      const novaUf = (json?.uf as string) ?? '';

      // Wagner 2026-05-27 — acumula campos preenchidos pra emitir 1 callback batch
      // ao final ao parent (ClienteSheet) atualizar draftContact/rows direto
      // sem depender de router.reload (que nao pega Inertia::defer cache).
      const contactPatch: Record<string, unknown> = {};
      escritosRef.current.zip_code = zipCode;
      if (novoBairro) escritosRef.current.neighborhood = novoBairro;

      if (novoLogr) {
        setAddressLine1(novoLogr);
        performSave('address_line_1', novoLogr, addressLine1);
        contactPatch.address_line_1 = novoLogr;
      }
      // Complemento de verdade ("Bloco B") — SOBRESCREVE
      // (política feedback-lookup-cnpj-sobrescreve-dados: dado oficial público).
      if (novoComplemento) {
        setAddressLine2(novoComplemento);
        performSave('address_line_2', novoComplemento, addressLine2);
        contactPatch.address_line_2 = novoComplemento;
      }
      if (novoBairro) {
        setNeighborhood(novoBairro);
        performSave('neighborhood', novoBairro, neighborhood);
        contactPatch.neighborhood = novoBairro;
      }
      if (novaCidade) {
        setCity(novaCidade);
        performSave('city', novaCidade, city);
        contactPatch.city = novaCidade;
      }
      if (novaUf) {
        setStateUf(novaUf);
        performSave('state', novaUf, stateUf);
        contactPatch.state = novaUf;
      }
      // Notifica parent pra atualizar draftContact/row -- evita cache stale
      // Inertia ao fechar+reabrir drawer pos lookup (bug Wagner 2026-05-27).
      if (Object.keys(contactPatch).length > 0) {
        onContactUpdated?.(contactPatch);
      }
      setCepLookup('ok');
      setCepLookupMsg('Endereço preenchido pelo ViaCEP.');
      setTimeout(() => {
        setCepLookup('idle');
        setCepLookupMsg(null);
      }, 2800);
    } catch (err) {
      setCepLookup('error');
      setCepLookupMsg('Falha ao consultar ViaCEP.');
       
      console.error('[EnderecoTab] cep lookup failed', err);
    }
  }, [zipCode, addressLine1, addressLine2, neighborhood, city, stateUf, performSave, onContactUpdated]);

  const handleUfChange = useCallback(
    (v: string) => {
      const prev = stateUf;
      if (prev === v) return;
      setStateUf(v);
      performSave('state', v, prev);
    },
    [stateUf, performSave]
  );

  // Cartão "Principal" = endereço da nota fiscal (o cadastro do cliente), no formato do cartão do
  // protótipo (clientes-page.jsx · CliEnderecoSection, `.cli-addr-card`). Decisão do dono em 2026-11-30.
  // O lápis abre os MESMOS campos de antes, com o mesmo autosave (PATCH /cliente/{id}/endereco): nada muda
  // em onde o dado é gravado. Sem endereço preenchido o cartão já nasce aberto pra digitar.
  const linha1 = [addressLine1, numero].filter(Boolean).join(', ');
  const linha2 = [neighborhood, city && stateUf ? `${city}/${stateUf}` : city || stateUf, zipCode ? `CEP ${zipCode}` : '']
    .filter(Boolean);
  const temEndereco = Boolean(addressLine1 || city || zipCode);

  // Rótulo do formulário de endereço do protótipo (`.cli-addr-f span`, medido: 9.5px/600, caixa alta, .04em).
  const rotulo = 'mb-[3px] text-[9.5px] font-semibold uppercase tracking-[.04em] leading-normal text-[var(--text-mute)]';

  // É o endereço da nota fiscal, então leva o destaque do cartão de entrega do protótipo
  // (`.cli-addr-card.is-entrega`): borda com 35% de `--accent` e faixa roxa de 3px à esquerda (2026-12-04).
  const principal = (
    <li
      className="rounded-lg border p-[10px_12px]"
      style={{
        borderColor: 'color-mix(in oklch, var(--accent) 35%, var(--border))',
        boxShadow: 'inset 3px 0 0 var(--accent)',
        background: 'var(--surface)',
      }}
      data-testid="endereco-principal"
    >
      <Inline gap={2} align="start" justify="between">
        <Inline wrap gap={0} className="gap-1.5">
          <span className="inline-flex items-center gap-1 text-[12px] font-semibold" style={{ color: 'var(--text)' }}>
            <MapPin className="size-[11px]" aria-hidden /> Endereço do cadastro
          </span>
          <span className="rounded px-1.5 py-0.5 text-[10px] font-medium" style={{ background: 'var(--bg-2)', color: 'var(--text-mute)' }}>Principal</span>
          <span className="rounded px-1.5 py-0.5 text-[10px] font-medium" style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}>Nota fiscal</span>
        </Inline>
        {!disabled && !editandoPrincipal && (
          <button type="button" onClick={() => setEditandoPrincipal(true)} title="Editar" aria-label="Editar endereço do cadastro"
            className="inline-flex size-6 items-center justify-center rounded hover:bg-[var(--bg-2)]" style={{ color: 'var(--text-mute)' }}>
            <Pencil className="size-[13px]" aria-hidden />
          </button>
        )}
      </Inline>
      {editandoPrincipal ? (
        <div className="mt-3 space-y-3">
          {/* G-07/G-12 (2026-12-02) — formulário no desenho do protótipo (`clientes-page.jsx` · `.cli-addr-form`):
              rótulo 9.5px/600 em caixa alta, campos aos pares CEP · Logradouro + Número · Complemento + Bairro ·
              Cidade + UF. Mesmos campos e mesmo autosave (PATCH /cliente/{id}/endereco). */}
          <Grid gap={3} className="md:grid-cols-2">
        <div className="md:col-span-2 md:w-1/2 md:pr-1.5">
          <Label variant="shadcn" htmlFor="ed-cep" className={rotulo}>
            CEP
          </Label>
          <Inline gap={2}>
            <Input
              variant="cowork"
              id="ed-cep"
              value={zipCode}
              placeholder="00000-000"
              disabled={disabled}
              inputMode="numeric"
              aria-invalid={!!cepError}
              aria-describedby={cepError ? 'ed-cep-error' : undefined}
              onChange={(e) => {
                const prev = zipCode;
                const v = maskCEP(e.target.value);
                setZipCode(v);
                scheduleAutosave('zip_code', v, prev);
              }}
              onBlur={(e) => {
                handleBlur('zip_code', e.target.value);
                if (onlyDigits(e.target.value).length === 8) {
                  handleCepLookup();
                }
              }}
              /* aria-invalid já dispara `.cw-input[aria-invalid="true"]` no CSS (border error) — não precisa className condicional duplicado */
            />
            <Button
              type="button"
              variant="outline"
              size="sm"
              disabled={disabled || cepLookup === 'loading' || onlyDigits(zipCode).length !== 8}
              onClick={handleCepLookup}
              className="shrink-0"
              aria-label="Buscar CEP no ViaCEP"
            >
              {cepLookup === 'loading' ? (
                <>
                  <Loader2 size={14} className="animate-spin" /> Buscando…
                </>
              ) : cepLookup === 'ok' ? (
                <>
                  <CheckCircle2 size={14} className="text-success-fg" /> Encontrado
                </>
              ) : (
                <>
                  <Search size={14} /> Buscar CEP
                </>
              )}
            </Button>
          </Inline>
          {cepLookupMsg && (
            <p
              className={`mt-1 text-xs ${cepLookup === 'error' ? 'text-destructive' : 'text-success-fg'}`}
              role="status"
              aria-live="polite"
            >
              {cepLookupMsg}
            </p>
          )}
          <FieldStatus
            error={cepError}
            errorId="ed-cep-error"
            saving={savingField === 'zip_code'}
            saved={savedField === 'zip_code'}
            backendError={errorField?.field === 'zip_code' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="ed-endereco" className={rotulo}>
            Logradouro
          </Label>
          <Input
            variant="cowork"
            id="ed-endereco"
            value={addressLine1}
            placeholder="Rua, avenida, alameda…"
            disabled={disabled}
            onChange={(e) => {
              const prev = addressLine1;
              const v = e.target.value;
              setAddressLine1(v);
              scheduleAutosave('address_line_1', v, prev);
            }}
            onBlur={(e) => handleBlur('address_line_1', e.target.value)}
          />
          <FieldStatus
            saving={savingField === 'address_line_1'}
            saved={savedField === 'address_line_1'}
            backendError={errorField?.field === 'address_line_1' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="ed-numero" className={rotulo}>
            Número
          </Label>
          <Input
            variant="cowork"
            id="ed-numero"
            value={numero}
            placeholder="123"
            disabled={disabled}
            onChange={(e) => {
              const prev = numero;
              const v = e.target.value;
              setNumero(v);
              scheduleAutosave('numero', v, prev);
            }}
            onBlur={(e) => handleBlur('numero', e.target.value)}
          />
          <FieldStatus
            saving={savingField === 'numero'}
            saved={savedField === 'numero'}
            backendError={errorField?.field === 'numero' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="ed-complemento" className={rotulo}>
            Complemento
          </Label>
          <Input
            variant="cowork"
            id="ed-complemento"
            value={addressLine2}
            placeholder="Apto, conjunto, sala…"
            disabled={disabled}
            onChange={(e) => {
              const prev = addressLine2;
              const v = e.target.value;
              setAddressLine2(v);
              scheduleAutosave('address_line_2', v, prev);
            }}
            onBlur={(e) => handleBlur('address_line_2', e.target.value)}
          />
          <FieldStatus
            saving={savingField === 'address_line_2'}
            saved={savedField === 'address_line_2'}
            backendError={errorField?.field === 'address_line_2' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="ed-bairro" className={rotulo}>
            Bairro
          </Label>
          <Input
            variant="cowork"
            id="ed-bairro"
            value={neighborhood}
            placeholder=""
            disabled={disabled}
            onChange={(e) => {
              const prev = neighborhood;
              const v = e.target.value;
              setNeighborhood(v);
              scheduleAutosave('neighborhood', v, prev);
            }}
            onBlur={(e) => handleBlur('neighborhood', e.target.value)}
          />
          <FieldStatus
            saving={savingField === 'neighborhood'}
            saved={savedField === 'neighborhood'}
            backendError={errorField?.field === 'neighborhood' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="ed-cidade" className={rotulo}>
            Cidade
          </Label>
          <Input
            variant="cowork"
            id="ed-cidade"
            value={city}
            placeholder=""
            disabled={disabled}
            onChange={(e) => {
              const prev = city;
              const v = e.target.value;
              setCity(v);
              scheduleAutosave('city', v, prev);
            }}
            onBlur={(e) => handleBlur('city', e.target.value)}
          />
          <FieldStatus
            saving={savingField === 'city'}
            saved={savedField === 'city'}
            backendError={errorField?.field === 'city' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="ed-uf" className={rotulo}>
            {foraDoBrasil(contact.country) ? `Estado (${contact.country?.trim()})` : 'UF'}
          </Label>
          {foraDoBrasil(contact.country) ? (
            <Input
              variant="cowork"
              id="ed-uf"
              value={stateUf}
              disabled={disabled}
              onChange={(e) => {
                const prev = stateUf;
                setStateUf(e.target.value);
                scheduleAutosave('state', e.target.value, prev);
              }}
              onBlur={(e) => handleBlur('state', e.target.value)}
            />
          ) : (
            <EstadoSelect id="ed-uf" className="w-full" valor={stateUf} aoEscolher={handleUfChange} disabled={disabled} />
          )}
          <FieldStatus
            saving={savingField === 'state'}
            saved={savedField === 'state'}
            backendError={errorField?.field === 'state' ? errorField.message : null}
          />
        </div>
          </Grid>
          {temEndereco && (
            <Inline gap={0} align="stretch" justify="end">
              <Button type="button" variant="outline" size="sm" onClick={() => setEditandoPrincipal(false)}>Concluir</Button>
            </Inline>
          )}
        </div>
      ) : (
        <>
          <p className="mt-1.5 text-[13px]" style={{ color: 'var(--text)' }}>
            {linha1 || '—'}{addressLine2 ? ` · ${addressLine2}` : ''}
          </p>
          {linha2.length > 0 && (
            <p className="mt-0.5 text-[12px]" style={{ color: 'var(--text-dim)' }}>{linha2.join(' · ')}</p>
          )}
        </>
      )}
    </li>
  );

  return (
    <div className="space-y-5">
      <EnderecosEntregaList contactId={contact.id} disabled={disabled} principal={principal} />
    </div>
  );
}

interface FieldStatusProps {
  error?: string | null;
  errorId?: string;
  saving?: boolean;
  saved?: boolean;
  backendError?: string | null;
}

function FieldStatus({ error, errorId, saving, saved, backendError }: FieldStatusProps) {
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
  return null;
}

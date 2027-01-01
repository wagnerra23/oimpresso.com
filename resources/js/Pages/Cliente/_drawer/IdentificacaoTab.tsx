// Wave C-FE — IdentificacaoTab.tsx
//
// Tab 1 do drawer 760px Cliente. PF/PJ toggle + dados de identificação.
// Refs: ADR 0179 · Charter Index.charter.md v3 · HANDOFF_CLIENTES.md §2.1
// Cowork blueprint: prototipo-ui/cowork/Wagner/legado/clientes/clientes-drawer.jsx (MORTO 2026-08-13 — sem fonte no repo)::SectionIdentificacao
//
// Contrato (combinado com Agent B + Agent C-BE):
//   PATCH /cliente/{id}/identificacao  body: { tipo, nome, fantasia, doc, ie, rg, nascimento, contato, cargo }
//   GET   /cliente/lookup/cnpj/{cnpj}  → { razao_social, fantasia, ie }
//
// Pegadinhas Tier 0 (LICOES_F3):
//  - Autosave on blur com debounce 800ms + optimistic UI + rollback em 4xx/5xx
//  - Validação mod 11 client-side é UX-only; backend revalida (ADR 0093 server-side)
//  - "Buscar CNPJ" é loader inline, NÃO modal aninhado (anti-padrão F3 T-AP-15)
//  - PT-BR em TODO label/placeholder/erro
//  - A11y: label htmlFor + aria-invalid + aria-describedby

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Loader2, Search, CheckCircle2, AlertCircle } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Grid, Inline } from '@/Components/layout';
import { estaEscondido } from '@/Lib/campo-escondido';
import { maskCPF, maskCNPJ, onlyDigits } from '@/Lib/br-mask';
import { validateCPF, validateCNPJ } from '@/Lib/br-validate';
import { ehCadastroNovo, lembrarTipo, tipoInicial } from './tipo-lembrado';
import TamanhosDaCliente from './TamanhosDaCliente';

export interface ContactInfo {
  id: number;
  name: string;
  tipo?: 'PF' | 'PJ' | null;
  fantasia?: string | null;
  cpf_cnpj_masked?: string | null;
  ie?: string | null;
  // G-09 (2026-12-02) — só PJ, como no protótipo `cliente-drawer760.jsx`.
  inscricao_municipal?: string | null;
  rg?: string | null;
  nascimento?: string | null;
  contato?: string | null;
  cargo?: string | null;
  tamanho_blusa?: string | null;
  tamanho_calca?: string | null;
  tamanho_calcado?: string | null;
  // ADR 0188 Onda 4 — flags multi-papel. Backend retorna bool (cast no
  // shapeContactResponse · MySQL int 0/1 → React bool). Default false se
  // ausente (contato pre-Onda 4 que não tem flags ainda em prod).
  is_customer?: boolean | null;
  is_supplier?: boolean | null;
  is_employee?: boolean | null;
  is_representative?: boolean | null;
  // Endereço completo — política Wagner 2026-05-22 (#1419 mergeado):
  // lookup CNPJ SOBRESCREVE dados cadastrais oficiais (Receita é fonte da
  // verdade). ContactInfo aceita PT-BR e canon UPOS pra compat dual na leitura.
  // UF (state/uf) usada também pra SEFAZ ConsultaCadastro (ADR 0186 #1431).
  cep?: string | null;
  zip_code?: string | null;
  endereco?: string | null;
  address_line_1?: string | null;
  bairro?: string | null;
  neighborhood?: string | null;
  cidade?: string | null;
  city?: string | null;
  uf?: string | null;
  state?: string | null;
  city_code?: string | null; // IBGE 7 digitos (NFe/NFSe)
  // Contatos — política Wagner 2026-05-22: lookup CNPJ SÓ preenche se vazio
  // (telefone/email da Receita pode diferir do contato real digitado pelo user).
  mobile?: string | null;
  tel?: string | null;
  email?: string | null;
}

export interface IdentificacaoTabProps {
  contact: ContactInfo;
  onSaved?: (field: string, value: unknown) => void;
  /**
   * Callback disparado APOS lookup CNPJ persistir endereco e/ou contato com
   * sucesso. Pai (ClienteSheet) usa pra `router.reload({ only: ['customers'] })`
   * -- refresca contact em rows pra EnderecoTab/ContatoTab re-renderizarem
   * com os campos preenchidos. Wagner 2026-05-22.
   */
  onCnpjEnderecoPersisted?: () => void;
  /**
   * Callback disparado após PATCH endereço/contato sucesso pra atualizar o
   * `draftContact` ou row no parent state DIRETAMENTE — sem depender de
   * router.reload (que pode não popular rows se paginação excluir o draft).
   *
   * Fix 2026-05-25 — Wagner reportou tab Endereço vazia após Buscar CNPJ.
   * Causa: contact prop em EnderecoTab vinha do draftContact placeholder
   * (vazio); PATCH /endereco salvava DB mas React state não atualizava.
   */
  onContactUpdated?: (patched: Record<string, unknown>) => void;
  /**
   * UC-VLOJ-805 — cadastro novo (`contact.id` 0 ou menor) ainda não existe no servidor: nada é gravado até haver um nome.
   * `onCriar` cria com o nome e devolve o id, ou o motivo da recusa; `onCriado` avisa, e o resto do que foi digitado é gravado em seguida.
   */
  onCriar?: (nome: string) => Promise<{ id: number } | { erro: string }>;
  onCriado?: (id: number, campos: Record<string, unknown>) => void;
  /** A loja usa os tamanhos da cliente: aparecem também em pessoa jurídica (UC-VLOJ-806). */
  tamanhosSempre?: boolean;
  disabled?: boolean;
}

type CnpjLookupState = 'idle' | 'loading' | 'ok' | 'error';

const DEBOUNCE_MS = 800;

function getCsrfToken(): string {
  return (
    (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? ''
  );
}

export default function IdentificacaoTab({
  contact,
  onSaved,
  onCnpjEnderecoPersisted,
  onContactUpdated,
  onCriar,
  onCriado,
  tamanhosSempre = false,
  disabled = false,
}: IdentificacaoTabProps) {
  // ── State local (optimistic UI — atualiza ANTES do fetch) ────────────
  const [tipo, setTipo] = useState<'PF' | 'PJ'>(() => tipoInicial(contact));
  const [nome, setNome] = useState<string>(contact.name ?? '');
  const [fantasia, setFantasia] = useState<string>(contact.fantasia ?? '');
  const [doc, setDoc] = useState<string>(contact.cpf_cnpj_masked ?? '');
  const [ie, setIe] = useState<string>(contact.ie ?? '');
  const [im, setIm] = useState<string>(contact.inscricao_municipal ?? '');
  const [rg, setRg] = useState<string>(contact.rg ?? '');
  const [nascimento, setNascimento] = useState<string>(contact.nascimento ?? '');
  const [contatoNome, setContatoNome] = useState<string>(contact.contato ?? '');
  const [cargo, setCargo] = useState<string>(contact.cargo ?? '');
  // ADR 0188 Onda 4 — flags multi-papel migradas pra ClassificacaoTab (UX
  // refactor Wagner 2026-05-25 · papel é classificação, não identidade).
  // Mantemos tipo definido em ContactInfo só pra retrocompat de quem ainda
  // lê do prop, mas state local foi removido daqui.

  const [savingField, setSavingField] = useState<string | null>(null);
  const [savedField, setSavedField] = useState<string | null>(null);
  const [errorField, setErrorField] = useState<{ field: string; message: string } | null>(null);
  const [cnpjLookup, setCnpjLookup] = useState<CnpjLookupState>('idle');
  const [cnpjLookupMsg, setCnpjLookupMsg] = useState<string | null>(null);

  const debounceTimersRef = useRef<Record<string, ReturnType<typeof setTimeout>>>({});
  const previousValuesRef = useRef<Record<string, unknown>>({});
  // UC-VLOJ-805 — id no servidor (0 ou menor = ainda não criado), o que espera por ele e a criação em andamento.
  const idRef = useRef(contact.id);
  const esperando = useRef<Record<string, unknown>>({});
  const criando = useRef<Promise<number> | null>(null);

  // Resincroniza quando muda de contato (drawer reabre com outro id)
  useEffect(() => {
    // O cadastro que acabou de nascer aqui: o que está na tela é o mais novo, e a pessoa pode estar digitando.
    if (idRef.current === contact.id) return;
    idRef.current = contact.id;
    esperando.current = {};
    setTipo(tipoInicial(contact));
    setNome(contact.name ?? '');
    setFantasia(contact.fantasia ?? '');
    setDoc(contact.cpf_cnpj_masked ?? '');
    setIe(contact.ie ?? '');
    setIm(contact.inscricao_municipal ?? '');
    setRg(contact.rg ?? '');
    setNascimento(contact.nascimento ?? '');
    setContatoNome(contact.contato ?? '');
    setCargo(contact.cargo ?? '');
    setErrorField(null);
    setSavedField(null);
    setCnpjLookup('idle');
    setCnpjLookupMsg(null);
  }, [contact.id]);

  // ── Validação inline (mod 11) ────────────────────────────────────────
  const docError = useMemo<string | null>(() => {
    if (!doc || estaEscondido(doc)) return null;
    if (tipo === 'PF') {
      const v = validateCPF(doc);
      if (v === false) return 'CPF inválido. Confere os dígitos.';
    } else {
      const v = validateCNPJ(doc);
      if (v === false) return 'CNPJ inválido. Confere o dígito verificador.';
    }
    return null;
  }, [doc, tipo]);

  const nomeError = useMemo<string | null>(() => {
    if (nome === '') return null; // só erro on blur via FormRequest
    if (nome.trim().length > 0 && nome.trim().length < 3) {
      return tipo === 'PJ' ? 'Razão social precisa de ao menos 3 caracteres.' : 'Nome precisa de ao menos 3 caracteres.';
    }
    return null;
  }, [nome, tipo]);

  // ── Autosave debounced ───────────────────────────────────────────────
  const performSave = useCallback(
    async (field: string, value: unknown, previousValue: unknown) => {
      if (disabled) return;
      if (idRef.current <= 0) {
        esperando.current[field] = value;
        if (field === 'nome' && String(value ?? '').trim() !== '') await criarComNome();
        return;
      }
      setSavingField(field);
      setErrorField(null);

      try {
        const r = await fetch(`/cliente/${idRef.current}/identificacao`, {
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
          // Rollback optimistic UI
          rollbackField(field, previousValue);
          let msg = `Erro ${r.status} ao salvar.`;
          if (r.status === 422) {
            const j = await r.json().catch(() => ({}));
            msg = j?.errors?.[field]?.[0] ?? j?.message ?? msg;
          } else if (r.status === 403) {
            msg = 'Sem permissão pra editar este cliente.';
          } else if (r.status === 404) {
            msg = 'Cliente não encontrado.';
          }
          setErrorField({ field, message: msg });
           
          console.error(`[IdentificacaoTab] autosave ${field} falhou`, { status: r.status, msg });
          return;
        }

        setSavedField(field);
        setTimeout(() => setSavedField((current) => (current === field ? null : current)), 1800);
        onSaved?.(field, value);
      } catch (err) {
        rollbackField(field, previousValue);
        setErrorField({ field, message: 'Falha de rede. Tente de novo.' });
         
        console.error(`[IdentificacaoTab] autosave ${field} network error`, err);
      } finally {
        setSavingField((current) => (current === field ? null : current));
      }
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps -- criarComNome só usa refs e as props desta renderização
    [contact.id, disabled, onSaved]
  );

  /** Cria o cadastro com o nome, uma vez só, e grava o que esperava por ele. Devolve o id (0 = não criou). */
  const criarComNome = (): Promise<number> => {
    if (idRef.current > 0) return Promise.resolve(idRef.current);
    if (criando.current) return criando.current;
    const nomeDigitado = String(esperando.current.nome ?? '').trim();
    if (nomeDigitado === '' || !onCriar) return Promise.resolve(0);
    setSavingField('nome');
    setErrorField(null);
    criando.current = onCriar(nomeDigitado)
      .then(async (r) => {
        if ('erro' in r) {
          setErrorField({ field: 'nome', message: r.erro });
          return 0;
        }
        idRef.current = r.id;
        const campos = esperando.current;
        esperando.current = {};
        setSavedField('nome');
        onCriado?.(r.id, campos);
        for (const [campo, valor] of Object.entries(campos)) {
          if (campo !== 'nome' || String(valor).trim() !== nomeDigitado) await performSave(campo, valor, null);
        }
        return r.id;
      })
      .finally(() => {
        criando.current = null;
        setSavingField((atual) => (atual === 'nome' ? null : atual));
      });
    return criando.current;
  };

  const rollbackField = useCallback((field: string, previousValue: unknown) => {
    if (field === 'tipo') setTipo((previousValue as 'PF' | 'PJ') ?? 'PJ');
    else if (field === 'nome') setNome((previousValue as string) ?? '');
    else if (field === 'fantasia') setFantasia((previousValue as string) ?? '');
    else if (field === 'doc') setDoc((previousValue as string) ?? '');
    else if (field === 'ie') setIe((previousValue as string) ?? '');
    else if (field === 'inscricao_municipal') setIm((previousValue as string) ?? '');
    else if (field === 'rg') setRg((previousValue as string) ?? '');
    else if (field === 'nascimento') setNascimento((previousValue as string) ?? '');
    else if (field === 'contato') setContatoNome((previousValue as string) ?? '');
    else if (field === 'cargo') setCargo((previousValue as string) ?? '');
  }, []);

  const scheduleAutosave = useCallback(
    (field: string, value: unknown, previousValue: unknown) => {
      if (debounceTimersRef.current[field]) {
        clearTimeout(debounceTimersRef.current[field]);
      }
      previousValuesRef.current[field] = previousValue;
      debounceTimersRef.current[field] = setTimeout(() => {
        // Parada no meio do nome não cria cadastro: ele nasce ao sair do campo (UC-VLOJ-805).
        if (idRef.current <= 0) { esperando.current[field] = value; return; }
        performSave(field, value, previousValuesRef.current[field]);
      }, DEBOUNCE_MS);
    },
    [performSave]
  );

  // UC-CIDX-41/48 — cadastro novo aberto em PF (pela memória ou pelo padrão): grava o tipo, como
  // se a pessoa tivesse clicado. Sem isso o banco ficaria sem tipo e, ao reabrir, a gaveta voltaria
  // em PJ com um CPF no campo de CNPJ. PJ lembrado não grava nada.
  useEffect(() => {
    if (disabled || !ehCadastroNovo(contact)) return;
    if (tipoInicial(contact) === 'PF') performSave('tipo', 'PF', 'PJ');
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [contact.id]);

  // Flush ao desmontar (não perde último digit)
  useEffect(() => {
    return () => {
      Object.values(debounceTimersRef.current).forEach((t) => clearTimeout(t));
    };
  }, []);

  // ── Handlers ─────────────────────────────────────────────────────────
  const handleBlur = useCallback(
    (field: string, value: unknown) => {
      // Não salva se erro de validação local
      if (field === 'doc' && docError) return;
      if (field === 'nome' && nomeError) return;
      const prev = previousValuesRef.current[field];
      // Trigger save imediato no blur (cancelando debounce — UX consistente com Cowork)
      if (debounceTimersRef.current[field]) {
        clearTimeout(debounceTimersRef.current[field]);
        delete debounceTimersRef.current[field];
      }
      performSave(field, value, prev);
    },
    [docError, nomeError, performSave]
  );

  const handleTipoChange = useCallback(
    (newTipo: 'PF' | 'PJ') => {
      const previous = tipo;
      if (previous === newTipo) return;
      setTipo(newTipo);
      lembrarTipo(newTipo); // UC-CIDX-41 — próximo "Novo cliente" abre neste tipo
      // Tipo é mutação imediata (não tem "digitação")
      performSave('tipo', newTipo, previous);
    },
    [tipo, performSave]
  );

  // ADR 0188 Onda 4 — handler `handlePapelToggle` migrado pra ClassificacaoTab
  // (UX refactor Wagner 2026-05-25 · papel é classificação, não identidade).

  // ── Lookup CNPJ — Técnica C ADR 0186: BrasilAPI + SEFAZ em PARALELO ──
  //
  // Promise.all dispara ambas as APIs simultaneamente. Merge por autoridade:
  //   - IE, cSit, indIEDest derivado → SEFAZ (única fonte autoritativa)
  //   - razão social → SEFAZ se presente, senão BrasilAPI
  //   - fantasia, QSA, telefone, email → BrasilAPI (SEFAZ não retorna)
  // UF do CNPJ alvo:
  //   - Inicial: contact.state (cadastro pré-existente) ou skip SEFAZ
  //   - Após BrasilAPI: usa json.state se chegou (BrasilAPI sempre retorna)
  // Warnings antecipados (ADR 0186 evolução): cSit≠habilitado → badge alerta
  // pra evitar rejeição NFe (478/487/770).
  const handleCnpjLookup = useCallback(async () => {
    const digits = onlyDigits(doc);
    if (digits.length !== 14) return;
    setCnpjLookup('loading');
    setCnpjLookupMsg(null);

    const headers = {
      Accept: 'application/json',
      'X-CSRF-TOKEN': getCsrfToken(),
    } as const;

    // ADR 0186 §Invariante #11 — timeout frontend (hardening 2026-05-23).
    // AbortController cancela fetch após N ms. Drawer NUNCA fica preso em
    // loading state. Padrão 8s — mais longo que SEFAZ típico (~1-3s) com folga.
    // Configurável via config('fiscal.sefaz_consulta_cadastro_frontend_timeout_ms').
    const FRONTEND_TIMEOUT_MS = 8000;

    try {
      // UF inicial — pre-SEFAZ. Se cadastro pré-existente tem UF, dispara SEFAZ
      // em paralelo com BrasilAPI. Senão espera BrasilAPI retornar com UF.
      const ufInicial = (contact.state ?? contact.uf ?? '').toUpperCase();

      // AbortControllers — 1 por fetch. Cancela após FRONTEND_TIMEOUT_MS.
      const brasilApiCtrl = new AbortController();
      const sefazCtrl = new AbortController();
      const brasilApiTimer = setTimeout(() => brasilApiCtrl.abort(), FRONTEND_TIMEOUT_MS);
      const sefazTimer = setTimeout(() => sefazCtrl.abort(), FRONTEND_TIMEOUT_MS);

      // Promise BrasilAPI — sempre dispara.
      const brasilApiP = fetch(`/cliente/lookup/cnpj/${digits}`, {
        headers,
        signal: brasilApiCtrl.signal,
      }).finally(() => clearTimeout(brasilApiTimer));

      // Promise SEFAZ — só dispara se já temos UF inicial supported.
      // Se não, vamos disparar após BrasilAPI revelar a UF do alvo.
      // Retorna Response | {aborted:true} | null pra distinguir timeout.
      type SefazFetchResult = Response | { aborted: true } | null;
      const sefazP: Promise<SefazFetchResult> = ufInicial.length === 2
        ? fetch(`/cliente/lookup/cnpj/${digits}/sefaz?uf=${encodeURIComponent(ufInicial)}`, {
            headers,
            signal: sefazCtrl.signal,
          })
            .then((r) => r as SefazFetchResult)
            .catch((e) => {
              if (e?.name === 'AbortError') {
                console.info('[IdentificacaoTab] SEFAZ inicial timeout 8s (graceful)');
                return { aborted: true } as SefazFetchResult;
              }
              console.warn('[IdentificacaoTab] SEFAZ inicial falhou (graceful)', e);
              return null;
            })
            .finally(() => clearTimeout(sefazTimer))
        : (clearTimeout(sefazTimer), Promise.resolve(null as SefazFetchResult));

      const [brasilApiR, sefazInicialR] = await Promise.all([brasilApiP, sefazP]);

      // Parse BrasilAPI primeiro (sempre primário, mesmo que SEFAZ não funcione).
      if (!brasilApiR.ok) {
        setCnpjLookup('error');
        setCnpjLookupMsg(brasilApiR.status === 404 ? 'CNPJ não encontrado na Receita.' : `Erro ${brasilApiR.status}.`);
        return;
      }
      const json = await brasilApiR.json();

      // ── Política Wagner 2026-05-22 (feedback-lookup-cnpj-sobrescreve-dados):
      //    Dados cadastrais oficiais → SOBRESCREVE (Receita é fonte da verdade).
      //    Contatos pessoais → SÓ se vazio (preserva contato real do user).
      // ── Identificação (sobrescreve) ────────────────────────────────────
      const novoNome = (json?.razao_social as string) ?? '';
      const novaFantasia = (json?.fantasia as string) ?? '';
      const ieBrasilApi = (json?.ie as string) ?? '';
      const ufBrasilApi = ((json?.state as string) ?? '').toUpperCase();

      // ── Parse SEFAZ inicial (Técnica C — paralelo) + detect timeout ─────
      let sefazData: Record<string, unknown> | null = null;
      let sefazReason: 'unsupported' | 'no_cert' | 'env_homolog' | 'sefaz_error' | 'sefaz_or_cert_error' | null = null;
      let sefazTimeoutFlag = false;
      const isAbortedResult = (r: SefazFetchResult): r is { aborted: true } =>
        r !== null && !('status' in r) && (r as { aborted?: boolean }).aborted === true;

      if (isAbortedResult(sefazInicialR)) {
        sefazTimeoutFlag = true;
      } else if (sefazInicialR && sefazInicialR.ok) {
        sefazData = await sefazInicialR.json().catch(() => null);
      } else if (sefazInicialR && 'status' in sefazInicialR && sefazInicialR.status === 404) {
        const errJson = await sefazInicialR.json().catch(() => ({}));
        sefazReason = (errJson?.reason as 'unsupported' | 'no_cert' | 'env_homolog' | 'sefaz_error' | 'sefaz_or_cert_error') ?? null;
      }

      // ── 2ª chance SEFAZ se BrasilAPI revelou UF nova ─────────────────────
      const ufFinal = ufBrasilApi || ufInicial;
      if (!sefazData && sefazReason !== 'unsupported' && ufFinal.length === 2 && ufFinal !== ufInicial) {
        const sefaz2Ctrl = new AbortController();
        const sefaz2Timer = setTimeout(() => sefaz2Ctrl.abort(), FRONTEND_TIMEOUT_MS);
        try {
          const rs2 = await fetch(`/cliente/lookup/cnpj/${digits}/sefaz?uf=${encodeURIComponent(ufFinal)}`, {
            headers,
            signal: sefaz2Ctrl.signal,
          });
          if (rs2.ok) {
            sefazData = await rs2.json();
          } else if (rs2.status === 404) {
            const errJson = await rs2.json().catch(() => ({}));
            sefazReason = (errJson?.reason as typeof sefazReason) ?? null;
          }
        } catch (e: any) {
          if (e?.name === 'AbortError') {
            sefazTimeoutFlag = true;
            console.info('[IdentificacaoTab] SEFAZ segunda chance timeout 8s (graceful)');
          } else {
            console.warn('[IdentificacaoTab] SEFAZ pós-BrasilAPI falhou (graceful)', e);
          }
        } finally {
          clearTimeout(sefaz2Timer);
        }
      }

      // ── Merge autoridade — razão social: SEFAZ primeiro, BrasilAPI fallback
      const nomeFinal = (sefazData?.nome as string) || novoNome;
      if (nomeFinal) {
        setNome(nomeFinal);
        // No cadastro novo é aqui que ele nasce: endereço e contato, abaixo, precisam do id.
        const gravando = performSave('nome', nomeFinal, nome);
        if (idRef.current <= 0) await gravando;
      }
      // Fantasia: só BrasilAPI tem.
      if (novaFantasia) {
        setFantasia(novaFantasia);
        performSave('fantasia', novaFantasia, fantasia);
      }
      // ── IE — SEFAZ é autoridade (Técnica C); BrasilAPI fallback geralmente vazia
      const ieFinal = ((sefazData?.ie as string) || ieBrasilApi || '').trim();
      if (ieFinal) {
        setIe(ieFinal);
        performSave('ie', ieFinal, ie);
      }

      // ── Endereço + IBGE (#1419 cross-tab fill — Receita é canônica, SOBRESCREVE)
      const enderecoCandidato: Record<string, string> = {};
      const zip = (json?.zip_code as string) ?? '';
      const addr1 = (json?.address_line_1 as string) ?? '';
      const neigh = (json?.neighborhood as string) ?? '';
      const cityVal = (json?.city as string) ?? '';
      const stateVal = (json?.state as string) ?? '';
      const cityCode = (json?.city_code as string) ?? '';
      if (zip) enderecoCandidato.zip_code = zip;
      if (addr1) enderecoCandidato.address_line_1 = addr1;
      if (neigh) enderecoCandidato.neighborhood = neigh;
      if (cityVal) enderecoCandidato.city = cityVal;
      if (stateVal) enderecoCandidato.state = stateVal;
      if (cityCode) enderecoCandidato.city_code = cityCode;

      let enderecoPreenchido = false;
      // O número que continua valendo: se a Receita trocou a rua, o da rua antiga sai (EnderecoDoContato::gravar).
      let numeroSalvo: unknown;
      if (Object.keys(enderecoCandidato).length > 0 && idRef.current > 0) {
        try {
          const re = await fetch(`/cliente/${idRef.current}/endereco`, {
            method: 'PATCH',
            headers: { ...headers, 'Content-Type': 'application/json' },
            body: JSON.stringify(enderecoCandidato),
          });
          enderecoPreenchido = re.ok;
          if (re.ok) numeroSalvo = ((await re.json().catch(() => null)) as { contact?: { numero?: unknown } } | null)?.contact?.numero;
          if (!re.ok) console.warn('[IdentificacaoTab] PATCH endereco pos-CNPJ falhou', re.status);
        } catch (err) {
          console.warn('[IdentificacaoTab] PATCH endereco network', err);
        }
      }

      // ── Contatos (#1419 — só se vazio, preserva contato real digitado)
      const contatoCandidato: Record<string, string> = {};
      const novoEmail = (json?.email as string) ?? '';
      const novoMobile = (json?.mobile as string) ?? '';
      if (novoEmail && !contact.email) contatoCandidato.email = novoEmail;
      if (novoMobile && !(contact.mobile ?? contact.tel)) contatoCandidato.mobile = novoMobile;

      let contatoPreenchido = false;
      if (Object.keys(contatoCandidato).length > 0 && idRef.current > 0) {
        try {
          const rc = await fetch(`/cliente/${idRef.current}/contato`, {
            method: 'PATCH',
            headers: { ...headers, 'Content-Type': 'application/json' },
            body: JSON.stringify(contatoCandidato),
          });
          contatoPreenchido = rc.ok;
          if (!rc.ok) console.warn('[IdentificacaoTab] PATCH contato pos-CNPJ falhou', rc.status);
        } catch (err) {
          console.warn('[IdentificacaoTab] PATCH contato network', err);
        }
      }

      // ── Campos derivados SEFAZ (#1431 Técnica C) — gatilhos NFe + UX warnings
      const certSrc = (sefazData?.cert_source as string) || '';
      let sefazSource: 'none' | 'primary' | 'institutional' | 'unsupported' | 'no_cert' | 'env_homolog' | 'sefaz_error' = 'none';
      const alertasSefaz = (sefazData?.alertas as Array<{ code: string; severity: string; msg: string }>) ?? [];

      if (sefazData) {
        sefazSource = certSrc === 'institutional_fallback' ? 'institutional' : 'primary';

        // Persist derivados via PATCH /identificacao (ADR 0186 §Decisão).
        const sefazPersist: Record<string, unknown> = {};
        if (sefazData.ind_ie_dest != null) sefazPersist.ind_ie_dest = sefazData.ind_ie_dest;
        if (sefazData.situacao_label != null) sefazPersist.sefaz_cad_sit = sefazData.situacao_label;
        if (sefazData.ind_cred_nfe != null) sefazPersist.sefaz_cad_ind_cred_nfe = sefazData.ind_cred_nfe;
        if (sefazData.consultado_em != null) sefazPersist.sefaz_cad_consultado_em = sefazData.consultado_em;
        if (Object.keys(sefazPersist).length > 0 && idRef.current > 0) {
          fetch(`/cliente/${idRef.current}/identificacao`, {
            method: 'PATCH',
            headers: { ...headers, 'Content-Type': 'application/json' },
            body: JSON.stringify(sefazPersist),
          }).catch((e) => console.warn('[IdentificacaoTab] PATCH SEFAZ persist falhou', e));
        }
      } else if (sefazReason === 'uf_unsupported') {
        sefazSource = 'unsupported';
      } else if (sefazReason === 'no_cert') {
        sefazSource = 'no_cert';
      } else if (sefazReason === 'env_homolog') {
        // Wagner 2026-05-27 follow-up: business em ambiente homologação (tpAmb=2)
        // → SEFAZ ConsultaCadastro requer produção. Early-check no backend evita
        // ~500ms-1s de auth fail com cadeia de cert de testes vs prod.
        sefazSource = 'env_homolog';
      } else if (sefazReason === 'sefaz_error' || sefazReason === 'sefaz_or_cert_error') {
        // Fix Wagner 2026-05-27: distingue erro SEFAZ (timeout/SOAP/parsing) de
        // cert faltando. Antes ambos caíam em 'no_cert' → badge "Configure cert A1"
        // mesmo com cert OK (gerou frustração: "já configurei!").
        // 'sefaz_or_cert_error' legacy mantido pra compat com backend pré-fix.
        sefazSource = 'sefaz_error';
      }

      // Fix 2026-05-25 — sincronizar contact state no parent direto (sem depender
      // de router.reload). Mantém compatibilidade com onCnpjEnderecoPersisted antigo.
      // Acumula campos PATCHados pra emitir 1 callback batch.
      const contactPatch: Record<string, unknown> = {};
      if (enderecoPreenchido) {
        if (zip) contactPatch.zip_code = zip;
        if (addr1) contactPatch.address_line_1 = addr1;
        if (neigh) contactPatch.neighborhood = neigh;
        if (numeroSalvo !== undefined) contactPatch.numero = numeroSalvo;
        if (cityVal) contactPatch.city = cityVal;
        if (stateVal) contactPatch.state = stateVal;
        if (cityCode) contactPatch.city_code = cityCode;
      }
      if (contatoPreenchido) {
        if (contatoCandidato.email) contactPatch.email = contatoCandidato.email;
        if (contatoCandidato.mobile) contactPatch.mobile = contatoCandidato.mobile;
      }
      if (novoNome) contactPatch.name = novoNome;
      if (novaFantasia) contactPatch.fantasia = novaFantasia;
      if (Object.keys(contactPatch).length > 0) {
        onContactUpdated?.(contactPatch);
      }

      // Refresca rows pro parent (EnderecoTab/ContatoTab re-renderizar) — #1419 callback
      if (enderecoPreenchido || contatoPreenchido) {
        onCnpjEnderecoPersisted?.();
      }

      // ── Badge UI — combina endereço/contato persistidos + SEFAZ source + alertas + timeout
      const fontesPartes: string[] = ['Receita'];
      if (enderecoPreenchido) fontesPartes.push('endereço');
      if (contatoPreenchido) fontesPartes.push('contato');
      const fontesMsg = fontesPartes.length === 1
        ? fontesPartes[0]
        : `${fontesPartes[0]} + ${fontesPartes.slice(1).join(' e ')}`;

      let mensagemBadge = `${fontesMsg} preenchidos.`;
      if (sefazSource === 'primary') {
        mensagemBadge = `${fontesMsg} + SEFAZ-${ufFinal} (seu certificado).`;
      } else if (sefazSource === 'institutional') {
        mensagemBadge = `${fontesMsg} + SEFAZ-${ufFinal} (cert oimpresso — configure o seu em /fiscal/config).`;
      } else if (sefazTimeoutFlag) {
        mensagemBadge = `${fontesMsg} preenchidos. SEFAZ-${ufFinal} demorou (8s) — tente de novo pra IE.`;
      } else if (sefazSource === 'unsupported') {
        mensagemBadge = `${fontesMsg} preenchidos. SEFAZ-${ufFinal} não disponível — preencha IE manual.`;
      } else if (sefazSource === 'no_cert') {
        mensagemBadge = `${fontesMsg} preenchidos. Configure cert A1 em /fiscal/config pra IE automática.`;
      } else if (sefazSource === 'env_homolog') {
        mensagemBadge = `${fontesMsg} preenchidos. Ambiente NFe em HOMOLOGAÇÃO — IE automática só funciona em produção. Configure em /fiscal/config → aba Ambiente.`;
      } else if (sefazSource === 'sefaz_error') {
        mensagemBadge = `${fontesMsg} preenchidos. SEFAZ-${ufFinal} indisponível agora — tente de novo em alguns minutos pra IE automática.`;
      }

      // Append alerta SEFAZ severity high/medium (evitar rejeição NFe antes da emissão).
      if (alertasSefaz.length > 0) {
        const alertaHigh = alertasSefaz.find((a) => a.severity === 'high');
        const alertaMed = alertasSefaz.find((a) => a.severity === 'medium');
        const principal = alertaHigh ?? alertaMed ?? alertasSefaz[0];
        if (principal) {
          mensagemBadge += ` ⚠️ ${principal.msg}`;
          setCnpjLookup('error');
        } else {
          setCnpjLookup('ok');
        }
      } else {
        setCnpjLookup('ok');
      }
      setCnpjLookupMsg(mensagemBadge);
      setTimeout(() => {
        setCnpjLookup('idle');
        setCnpjLookupMsg(null);
      }, 6000); // alerta SEFAZ merece 6s pra leitura
    } catch (err) {
      setCnpjLookup('error');
      setCnpjLookupMsg('Falha ao consultar Receita.');
       
      console.error('[IdentificacaoTab] cnpj lookup failed', err);
    }
  }, [doc, nome, fantasia, ie, performSave, contact, onCnpjEnderecoPersisted, onContactUpdated]);

  // ── Render ───────────────────────────────────────────────────────────
  const isPJ = tipo === 'PJ';

  // G-06/G-07 (2026-12-02) — forma do protótipo `cliente-drawer760.jsx` (CdIdentificacao):
  // seletor PJ | PF em duas metades, rótulo em caixa alta 10.5px e a dica EMBAIXO do campo
  // (`.cd-f-l` / `.cd-f-h`), grade de 12px. `variant="shadcn"` tira o `.cw-label` (fora de
  // @layer), senão o utilitário perde para ele.
  const rotulo = 'mb-1 text-[10.5px] font-normal uppercase tracking-[.06em] leading-normal text-[var(--text-dim)]';
  const opcaoTipo = (ativo: boolean) =>
    `h-[30px] rounded-[6px] px-3 text-[12.5px] transition-colors ${
      ativo ? 'bg-background font-semibold text-foreground shadow-sm' : 'font-medium text-muted-foreground hover:text-foreground'
    }`;

  return (
    <div className="space-y-[14px]">
      {/* Tipo de pessoa — PJ primeiro, largura toda (G-06) */}
      <Grid cols={2} gap={0} role="radiogroup" aria-label="Tipo de pessoa" className="rounded-[8px] border border-border bg-[var(--bg-2)] p-[2px]">
        <button
          type="button"
          role="radio"
          aria-checked={tipo === 'PJ'}
          disabled={disabled}
          onClick={() => handleTipoChange('PJ')}
          className={opcaoTipo(tipo === 'PJ')}
        >
          Pessoa jurídica
        </button>
        <button
          type="button"
          role="radio"
          aria-checked={tipo === 'PF'}
          disabled={disabled}
          onClick={() => handleTipoChange('PF')}
          className={opcaoTipo(tipo === 'PF')}
        >
          Pessoa física
        </button>
      </Grid>

      {/* Wagner 2026-05-25 UX feedback: secao "Papeis" movida pra
          ClassificacaoTab (semantica correta — papel e categorizacao, nao
          identidade). Identificacao agora foca em PF/PJ + nome + CPF/CNPJ
          (quem o contato e), e Classificacao trata todos os papeis cadastrais
          (como o sistema categoriza esse contato). */}

      <Grid gap={3} className="md:grid-cols-2">
        <div className="md:col-span-2">
          <Label variant="shadcn" htmlFor="id-nome" className={rotulo}>
            {isPJ ? 'Razão social' : 'Nome completo'}
          </Label>
          <Input
            variant="cowork"
            id="id-nome"
            value={nome}
            placeholder={isPJ ? 'Ex.: Dragão Verde Comunicação Visual Ltda' : 'Ex.: Marina Costa'}
            disabled={disabled}
            aria-required
            aria-invalid={!!nomeError}
            aria-describedby={nomeError ? 'id-nome-error' : undefined}
            onChange={(e) => {
              const prev = nome;
              const v = e.target.value;
              setNome(v);
              scheduleAutosave('nome', v, prev);
            }}
            onBlur={(e) => handleBlur('nome', e.target.value)}
            className={nomeError ? 'border-destructive focus-visible:ring-destructive' : ''}
          />
          <FieldStatus
            error={nomeError}
            errorId="id-nome-error"
            saving={savingField === 'nome'}
            saved={savedField === 'nome'}
            backendError={errorField?.field === 'nome' ? errorField.message : null}
            hint={contact.id <= 0 ? 'O cadastro é criado quando você preenche o nome.' : null}
          />
        </div>

        {/* G-08 — "Como é conhecido" também na PF (mesma coluna `fantasia`) */}
        <div className="md:col-span-2">
          <Label variant="shadcn" htmlFor="id-fantasia" className={rotulo}>
            {isPJ ? 'Nome fantasia' : 'Como é conhecido'}
          </Label>
          <Input
            variant="cowork"
            id="id-fantasia"
            value={fantasia}
            placeholder="Como o cliente é conhecido"
            disabled={disabled}
            onChange={(e) => {
              const prev = fantasia;
              const v = e.target.value;
              setFantasia(v);
              scheduleAutosave('fantasia', v, prev);
            }}
            onBlur={(e) => handleBlur('fantasia', e.target.value)}
          />
          <FieldStatus
            hint="Como o cliente é conhecido"
            saving={savingField === 'fantasia'}
            saved={savedField === 'fantasia'}
            backendError={errorField?.field === 'fantasia' ? errorField.message : null}
          />
        </div>

        {/* Documento (CPF ou CNPJ) + botão Buscar CNPJ */}
        <div>
          <Label variant="shadcn" htmlFor="id-doc" className={rotulo}>
            {isPJ ? 'CNPJ' : 'CPF'}
          </Label>
          <Inline gap={2}>
            <Input
              variant="cowork"
              id="id-doc"
              value={doc}
              placeholder={isPJ ? '00.000.000/0000-00' : '000.000.000-00'} // pii-allowlist máscara visual de input
              disabled={disabled || estaEscondido(doc)}
              inputMode="numeric"
              aria-invalid={!!docError}
              aria-describedby={docError ? 'id-doc-error' : undefined}
              onChange={(e) => {
                const prev = doc;
                const masked = isPJ ? maskCNPJ(e.target.value) : maskCPF(e.target.value);
                setDoc(masked);
                scheduleAutosave('doc', masked, prev);
              }}
              onBlur={(e) => handleBlur('doc', e.target.value)}
              className={docError ? 'border-destructive focus-visible:ring-destructive' : ''}
            />
            {isPJ && (
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={disabled || cnpjLookup === 'loading' || onlyDigits(doc).length !== 14}
                onClick={handleCnpjLookup}
                className="shrink-0"
                aria-label="Buscar CNPJ na Receita Federal"
              >
                {cnpjLookup === 'loading' ? (
                  <>
                    <Loader2 size={14} className="animate-spin" /> Buscando…
                  </>
                ) : cnpjLookup === 'ok' ? (
                  <>
                    <CheckCircle2 size={14} className="text-success-fg" /> Encontrado
                  </>
                ) : (
                  <>
                    <Search size={14} /> Buscar
                  </>
                )}
              </Button>
            )}
          </Inline>
          {cnpjLookupMsg && (
            <p
              className={`mt-1 text-xs ${
                cnpjLookup === 'error' ? 'text-destructive' : 'text-success-fg'
              }`}
              role="status"
              aria-live="polite"
            >
              {cnpjLookupMsg}
            </p>
          )}
          <FieldStatus
            hint={isPJ && !cnpjLookupMsg ? 'Busca na Receita preenche razão social e endereço' : null}
            error={docError}
            errorId="id-doc-error"
            saving={savingField === 'doc'}
            saved={savedField === 'doc'}
            backendError={errorField?.field === 'doc' ? errorField.message : null}
          />
        </div>

        {/* IE (PJ) ou RG (PF) */}
        {isPJ ? (
          <div>
            <Label variant="shadcn" htmlFor="id-ie" className={rotulo}>
              Inscrição estadual
            </Label>
            <Input
              variant="cowork"
              id="id-ie"
              value={ie}
              placeholder="000.000.000.000"
              disabled={disabled}
              onChange={(e) => {
                const prev = ie;
                const v = e.target.value;
                setIe(v);
                scheduleAutosave('ie', v, prev);
              }}
              onBlur={(e) => handleBlur('ie', e.target.value)}
            />
            <FieldStatus
              saving={savingField === 'ie'}
              saved={savedField === 'ie'}
              backendError={errorField?.field === 'ie' ? errorField.message : null}
            />
          </div>
        ) : (
          <div>
            <Label variant="shadcn" htmlFor="id-rg" className={rotulo}>
              RG
            </Label>
            <Input
              variant="cowork"
              id="id-rg"
              value={rg}
              placeholder="00.000.000-0"
              disabled={disabled}
              onChange={(e) => {
                const prev = rg;
                const v = e.target.value;
                setRg(v);
                scheduleAutosave('rg', v, prev);
              }}
              onBlur={(e) => handleBlur('rg', e.target.value)}
            />
            <FieldStatus
              saving={savingField === 'rg'}
              saved={savedField === 'rg'}
              backendError={errorField?.field === 'rg' ? errorField.message : null}
            />
          </div>
        )}

        {/* G-09 — Inscrição municipal (PJ), coluna `contacts.inscricao_municipal` */}
        {isPJ ? (
          <div>
            <Label variant="shadcn" htmlFor="id-im" className={rotulo}>
              Inscrição municipal
            </Label>
            <Input
              variant="cowork"
              id="id-im"
              value={im}
              placeholder="000000"
              disabled={disabled}
              onChange={(e) => {
                const prev = im;
                const v = e.target.value;
                setIm(v);
                scheduleAutosave('inscricao_municipal', v, prev);
              }}
              onBlur={(e) => handleBlur('inscricao_municipal', e.target.value)}
            />
            <FieldStatus
              saving={savingField === 'inscricao_municipal'}
              saved={savedField === 'inscricao_municipal'}
              backendError={errorField?.field === 'inscricao_municipal' ? errorField.message : null}
            />
          </div>
        ) : (
          <div>
            <Label variant="shadcn" htmlFor="id-nascimento" className={rotulo}>
              Data de nascimento
            </Label>
            <Input
              variant="cowork"
              id="id-nascimento"
              type="date"
              value={nascimento}
              disabled={disabled}
              onChange={(e) => {
                const prev = nascimento;
                const v = e.target.value;
                setNascimento(v);
                scheduleAutosave('nascimento', v, prev);
              }}
              onBlur={(e) => handleBlur('nascimento', e.target.value)}
            />
            <FieldStatus
              hint="opcional"
              saving={savingField === 'nascimento'}
              saved={savedField === 'nascimento'}
              backendError={errorField?.field === 'nascimento' ? errorField.message : null}
            />
          </div>
        )}

        {/* G-08 — Contato principal e Cargo valem para PF e PJ */}
        <div>
          <Label variant="shadcn" htmlFor="id-contato" className={rotulo}>
            Contato principal
          </Label>
          <Input
            variant="cowork"
            id="id-contato"
            value={contatoNome}
            placeholder="Nome do responsável"
            disabled={disabled}
            onChange={(e) => {
              const prev = contatoNome;
              const v = e.target.value;
              setContatoNome(v);
              scheduleAutosave('contato', v, prev);
            }}
            onBlur={(e) => handleBlur('contato', e.target.value)}
          />
          <FieldStatus
            hint="opcional"
            saving={savingField === 'contato'}
            saved={savedField === 'contato'}
            backendError={errorField?.field === 'contato' ? errorField.message : null}
          />
        </div>

        <div>
          <Label variant="shadcn" htmlFor="id-cargo" className={rotulo}>
            Cargo do contato
          </Label>
          <Input
            variant="cowork"
            id="id-cargo"
            value={cargo}
            placeholder="Ex.: Diretor de marketing"
            disabled={disabled}
            onChange={(e) => {
              const prev = cargo;
              const v = e.target.value;
              setCargo(v);
              scheduleAutosave('cargo', v, prev);
            }}
            onBlur={(e) => handleBlur('cargo', e.target.value)}
          />
          <FieldStatus
            hint="opcional"
            saving={savingField === 'cargo'}
            saved={savedField === 'cargo'}
            backendError={errorField?.field === 'cargo' ? errorField.message : null}
          />
        </div>
      </Grid>
      {(tipo === 'PF' || tamanhosSempre) && (
        <TamanhosDaCliente
          contact={contact} disabled={disabled} salvar={(campo, valor) => void performSave(campo, valor, null)}
          aviso={(campo) => <FieldStatus saving={savingField === campo} saved={savedField === campo} backendError={errorField?.field === campo ? errorField.message : null} />}
        />
      )}
    </div>
  );
}

// ── Subcomponente: feedback "Salvando…/Salvo/Erro" ─────────────────────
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

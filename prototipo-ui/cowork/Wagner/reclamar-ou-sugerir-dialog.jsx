// Reclamar ou sugerir — protótipo do diálogo global (Voz do Cliente, ADR 0105 · ADR 0495).
//
// ── POR QUE EXISTE ────────────────────────────────────────────────────────────────
// O botão "Reclamar ou sugerir" fica no pé da barra lateral de TODA tela do AppShellV2 e
// abre este diálogo. Ele foi para produção sem protótipo nenhum (auditoria VozDoCliente
// 2026-12-22, eixo 6). Este arquivo é a fonte de design dele.
//
// Produção:  resources/js/Components/shared/ReclamarOuSugerir.tsx
// Contrato:  resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-05..UC-SHELL-08)
//
// ── O QUE MOSTRA ──────────────────────────────────────────────────────────────────
// Os cinco estados do diálogo, lado a lado com um seletor:
//   aberto · enviando · sucesso · erro · sem empresa
// O aviso de finalidade e do que fica gravado (a tela e o primeiro nome) aparece antes do
// envio, em todos os estados com o formulário.
//
// ── ACESSIBILIDADE ────────────────────────────────────────────────────────────────
// - O Modal do DS prende o foco no diálogo (Tab/Shift+Tab circulam), fecha no Esc e devolve
//   o foco a quem abriu. Nada disso é reimplementado aqui.
// - Todo campo tem rótulo: o Textarea do DS embrulha o controle num <label>; os dois
//   Segmented recebem ariaLabel.
// - Resultado anunciado: sucesso numa região aria-live="polite" (role=status); erro e
//   "sem empresa" em role=alert, que o leitor de tela anuncia na hora.
// - Enviando: o botão fica desabilitado, com aria-busy, e o texto muda para "Enviando…".
//
// ── COMO ABRIR ────────────────────────────────────────────────────────────────────
// Página isolada: o arquivo NÃO entra no oimpresso.com.html (dono: sessão Chamados). Ele
// monta sozinho num elemento #reclamar-ou-sugerir-root, se existir na página. Para ver,
// use o Artefato publicado a partir deste arquivo (link no PR). Os dados de exemplo são
// fictícios: sem nome de pessoa real e sem valor.
//
// Só tokens do DS (var(--text), var(--text-dim), var(--border), var(--sb-bg) da barra preta).
// Nenhuma cor nova, nenhum emoji.
(() => {
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};

const TIPOS = [
  { value: "problema", label: "Problema" },
  { value: "sugestao", label: "Sugestão" },
  { value: "elogio", label: "Elogio" },
];
const SEVERIDADES = [
  { value: "1", label: "Incomoda" },
  { value: "2", label: "Atrapalha" },
  { value: "3", label: "Trava uma tarefa" },
  { value: "4", label: "Impede de trabalhar" },
];
const PERGUNTA = {
  problema: "O que aconteceu?",
  sugestao: "O que você sugere?",
  elogio: "O que funcionou bem?",
};

// Mesmos textos da produção (ReclamarOuSugerir.tsx). Mudou lá, muda aqui.
const AVISO_DO_QUE_VAI =
  "Junto com o que você escrever, ficam gravados a tela em que você está e o seu primeiro nome, para quem cuida do sistema entender o relato e responder.";
const MSG_RECEBIDO = "Recebido. Obrigado — isso vai para a fila de melhorias.";
const MSG_ERRO = "Não foi possível enviar agora. Tente de novo.";
const MSG_SEM_EMPRESA =
  "Sua sessão não está ligada a nenhuma empresa, então o relato não pôde ser gravado. Saia e entre de novo.";

const TELA_EXEMPLO = "Vendas · Nova venda";
const TEXTO_EXEMPLO = "Cliquei em Salvar e a tela não respondeu.";

const ESTADOS = [
  { value: "aberto", label: "Aberto" },
  { value: "enviando", label: "Enviando" },
  { value: "sucesso", label: "Sucesso" },
  { value: "erro", label: "Erro" },
  { value: "sem-empresa", label: "Sem empresa" },
];

function Rotulo({ id, children }) {
  return (
    <span id={id} style={{ fontSize: 10.5, fontWeight: 600, letterSpacing: ".04em", textTransform: "uppercase", color: "var(--text-mute)" }}>
      {children}
    </span>
  );
}

/** O corpo do diálogo, controlado pelo estado escolhido no seletor. */
function ReclamarOuSugerirDialogo({ estado, onFechar }) {
  const { Modal, Button, Segmented, Textarea, Alert } = DS();
  const [tipo, setTipo] = React.useState("problema");
  const [texto, setTexto] = React.useState(estado === "aberto" ? "" : TEXTO_EXEMPLO);
  const [severidade, setSeveridade] = React.useState(estado === "aberto" ? "" : "3");

  React.useEffect(() => {
    setTexto(estado === "aberto" ? "" : TEXTO_EXEMPLO);
    setSeveridade(estado === "aberto" ? "" : "3");
  }, [estado]);

  if (!Modal) return <p style={{ color: "var(--text-dim)" }}>Design System não carregou.</p>;

  // Sucesso: o diálogo fecha e só o aviso de recebido fica na tela, anunciado ao leitor.
  if (estado === "sucesso") return null;

  const enviando = estado === "enviando";
  const erro = estado === "erro" ? MSG_ERRO : estado === "sem-empresa" ? MSG_SEM_EMPRESA : null;

  return (
    <Modal
      open
      onClose={onFechar}
      title="Reclamar ou sugerir"
      width={520}
      footer={
        <>
          <Button variant="ghost" onClick={onFechar}>Cancelar</Button>
          <span aria-busy={enviando ? "true" : undefined} style={{ display: "inline-flex" }}>
            <Button variant="primary" disabled={enviando}>{enviando ? "Enviando…" : "Enviar"}</Button>
          </span>
        </>
      }
    >
      <div style={{ display: "flex", flexDirection: "column", gap: 16, color: "var(--text)" }}>
        <p style={{ margin: 0, color: "var(--text-dim)" }} data-contract="reclamar-aviso">
          {AVISO_DO_QUE_VAI}
        </p>

        <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
          <Rotulo id="rs-tipo">Tipo</Rotulo>
          <Segmented ariaLabel="Tipo" options={TIPOS} value={tipo} onChange={setTipo} />
        </div>

        <Textarea
          label={PERGUNTA[tipo]}
          rows={5}
          value={texto}
          placeholder={tipo === "problema" ? "Ex.: cliquei em Salvar e a tela não respondeu." : undefined}
          disabled={enviando}
          onChange={(e) => setTexto(e.target.value)}
        />

        {tipo === "problema" && (
          <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
            <Rotulo id="rs-sev">Quanto atrapalha? (opcional)</Rotulo>
            <Segmented ariaLabel="Quanto atrapalha" options={SEVERIDADES} value={severidade} onChange={setSeveridade} size="sm" />
          </div>
        )}

        <p style={{ margin: 0, fontSize: 12, color: "var(--text-mute)" }}>
          Tela que vai junto: <strong style={{ color: "var(--text-dim)" }}>{TELA_EXEMPLO}</strong>
        </p>

        {erro && (
          <div role="alert">
            <Alert tone={estado === "sem-empresa" ? "warn" : "danger"}>{erro}</Alert>
          </div>
        )}
      </div>
    </Modal>
  );
}

/** Página do protótipo: seletor de estado + a tela de fundo com o gatilho na barra lateral. */
function ReclamarOuSugerirPrototipo() {
  const { Segmented, Toast } = DS();
  const [estado, setEstado] = React.useState("aberto");
  const [fechado, setFechado] = React.useState(false);

  React.useEffect(() => setFechado(false), [estado]);

  return (
    <div className="cockpit" style={{ minHeight: "100vh", background: "var(--bg)", color: "var(--text)", font: "400 14px/1.5 var(--font-sans)" }}>
      <header style={{ display: "flex", alignItems: "center", gap: 16, padding: "12px 20px", borderBottom: "1px solid var(--border)", background: "var(--surface)", position: "relative", zIndex: 80 }}>
        <strong style={{ fontSize: 14 }}>Reclamar ou sugerir — estados do diálogo</strong>
        {Segmented && <Segmented ariaLabel="Estado do diálogo" options={ESTADOS} value={estado} onChange={setEstado} size="sm" />}
        {fechado && (
          <button type="button" onClick={() => setFechado(false)} style={{ marginLeft: "auto", background: "none", border: "1px solid var(--border)", borderRadius: 6, padding: "4px 10px", color: "var(--text)", cursor: "pointer" }}>
            Abrir de novo
          </button>
        )}
      </header>

      <div style={{ display: "grid", gridTemplateColumns: "220px 1fr", minHeight: "calc(100vh - 53px)" }}>
        <aside data-sidebar="dark-fixo" style={{ background: "var(--sb-bg)", color: "var(--sb-text)", display: "flex", flexDirection: "column", justifyContent: "flex-end", padding: 12 }}>
          <button type="button" aria-label="Reclamar ou sugerir" onClick={() => setFechado(false)}
            style={{ display: "flex", alignItems: "center", gap: 8, background: "none", border: 0, color: "inherit", padding: "8px 10px", borderRadius: 6, cursor: "pointer", font: "inherit", fontSize: 13 }}>
            <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" /><path d="M12 7v4" /><path d="M12 15h.01" /></svg>
            Reclamar ou sugerir
          </button>
        </aside>
        <main data-screen-label={TELA_EXEMPLO} style={{ padding: 24, color: "var(--text-dim)" }}>
          A tela em que a pessoa estava fica atrás do diálogo. O rótulo dela (<code>data-screen-label</code>)
          e a URL vão junto com o relato, sem a pessoa digitar.
        </main>
      </div>

      {!fechado && <ReclamarOuSugerirDialogo estado={estado} onFechar={() => setFechado(true)} />}

      {/* Resultado anunciado. Sempre no DOM, para o leitor de tela pegar a mudança. */}
      <div role="status" aria-live="polite" style={{ position: "fixed", left: 0, right: 0, bottom: 24, display: "flex", justifyContent: "center", pointerEvents: "none", zIndex: 90 }}>
        {estado === "sucesso" && Toast && <Toast tone="ok">{MSG_RECEBIDO}</Toast>}
      </div>
    </div>
  );
}

window.ReclamarOuSugerirDialogo = ReclamarOuSugerirDialogo;
window.ReclamarOuSugerirPrototipo = ReclamarOuSugerirPrototipo;

// Monta sozinho só onde existe o alvo; no host do protótipo não faz nada.
const alvo = document.getElementById("reclamar-ou-sugerir-root");
if (alvo && window.ReactDOM) ReactDOM.createRoot(alvo).render(<ReclamarOuSugerirPrototipo />);
})();

// jana-unica-page.jsx — a Jana em tela única dentro do shell, aberta pelo item "Jana" do menu.
// A tela mora em jana-tela-unica.html (fonte única, ADR 0438): este arquivo só a busca e a monta numa
// shadow root pelo montador de prototipo-html-page.jsx. Nada do conteúdo é copiado para cá.
//   · o menu lateral do HTML solto some: aqui quem manda é o menu do sistema;
//   · a tela fica viva ao trocar de rota (a conversa não recomeça quando a pessoa volta);
//   · o número de decisões esperando vai para o contador do item "Jana" no menu.
// A versão em abas (como está no sistema hoje) segue na rota "chat", fora do menu.
(() => {
const { useEffect, useRef, useState } = React;
const CSS = `:host{height:100%}.sb{display:none!important}.app{grid-template-columns:minmax(0,1fr)!important}
/* até 768px o botão do menu do sistema fica sobre o canto esquerdo */
@media(max-width:768px){.top{padding-left:58px}.av{display:none}}`;
let no = null;

function avisarMenu(root) {
  const b = root.getElementById("nsb");
  if (!b) return;
  const manda = () => window.dispatchEvent(new CustomEvent("oi:jana-decisoes", { detail: parseInt(b.textContent, 10) || 0 }));
  new MutationObserver(manda).observe(b, { childList: true, characterData: true, subtree: true });
  manda();
}

function JanaUnicaPage() {
  const caixa = useRef(null);
  const [erro, setErro] = useState("");
  useEffect(() => {
    let vivo = true;
    const tema = () => no && no.setAttribute("data-theme", document.documentElement.dataset.theme || "dark");
    const mo = new MutationObserver(tema);
    mo.observe(document.documentElement, { attributes: true, attributeFilter: ["data-theme"] });
    const por = () => { if (!vivo || !caixa.current) return; tema(); caixa.current.appendChild(no); };
    const abrir = async () => {
      if (!no) {
        const r = await fetch("jana-tela-unica.html");
        if (!r.ok) throw new Error("jana-tela-unica.html respondeu " + r.status);
        const texto = await r.text();
        if (no) return por();
        const novo = document.createElement("div");
        novo.style.height = "100%";
        if (vivo && caixa.current) caixa.current.appendChild(novo);
        no = novo;
        avisarMenu(window.montarProtoHtml(novo, texto, { css: CSS, eventosNaRaiz: true }));
      }
      por();
    };
    abrir().catch((e) => { no = null; if (vivo) setErro(e.message); });
    return () => { vivo = false; mo.disconnect(); };
  }, []);
  return (
    <div data-screen-label="Jana — tela única" style={{ height: "100%", overflow: "hidden" }}>
      {erro && <div className="proto-html-erro" role="alert">Não abriu a tela da Jana: {erro}</div>}
      <div ref={caixa} style={{ height: "100%" }} />
    </div>);
}
window.JanaUnicaPage = JanaUnicaPage;
})();

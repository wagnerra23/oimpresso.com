// forja-cmdk.jsx — folha de atalhos do teclado (?).
// Extraído de forja-page.jsx (Onda 1).
function FjCheatSheet({ onClose }) {
  const rows = [
    ["J / K", "descer e subir na lista"], ["↵", "abrir a tarefa"], ["/", "buscar"],
    ["p", "fixar no topo"], ["x", "selecionar"], ["v", "Lista ou Quadro"], ["?", "esta ajuda"], ["Esc", "fechar"],
  ];
  return (
    <div className="fj-pal-back" onClick={onClose}>
      <div className="fj-cheat" onClick={e => e.stopPropagation()}>
        <div className="fj-cheat-head"><b>Atalhos</b><button className="icon-btn" onClick={onClose}><I.x size={13}/></button></div>
        <ul className="fj-cheat-list">
          {rows.map(([k, l], idx) => (<li key={idx}><span className="fj-cheat-keys">{k.split(" ").map((p, j) => (p === "/" && k !== "/") || p === "ou" ? <span key={j} className="fj-cheat-or">{p}</span> : <kbd key={j}>{p}</kbd>)}</span><span>{l}</span></li>))}
        </ul>
      </div>
    </div>
  );
}
window.FjCheatSheet = FjCheatSheet;

// compras-select.jsx — campo de seleção do módulo Compras (window.CmpSelect).
// O Select do DS é um <select> nativo: a lista de opções abre no estilo do sistema operacional,
// fora do DS. Aqui a lista é o DropdownMenu do DS (superfície, borda, sombra, teclado ↑/↓/↵/esc
// e destaque em accent) e o campo copia a caixa e o rótulo do Select do DS.
// Nasceu dentro da lista de Compras (compras-page.jsx); saiu para cá para a Nova compra, a matriz
// de grade e a Reposição usarem o mesmo campo. Carrega antes dos outros arquivos de Compras.
// onChange recebe o VALOR escolhido (não um evento).
(() => {
function CmpSelect({ id, label, value, onChange, options, help, error }) {
  const { DropdownMenu } = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
  const I = window.I || {};
  const ref = React.useRef(null);
  const [w, setW] = React.useState(200);
  React.useLayoutEffect(() => { if (ref.current) setW(Math.max(200, ref.current.offsetWidth)); }, []);
  const atual = options.find((o) => o.value === value) || options[0];
  const rotId = "cmp-sel-" + id;
  const notaId = rotId + "-nota";
  const nota = error ? "⚠ " + error : help;
  const marca = (on) => on && I.check ? React.createElement(I.check, { size: 14 }) : <span aria-hidden="true" />;
  return (
    <div className="cmp-sel" ref={ref}>
      <span className={"cmp-sel-rot" + (error ? " erro" : "")} id={rotId}>{label}</span>
      {DropdownMenu &&
        <DropdownMenu align="start" width={w}
          trigger={({ open, onClick }) =>
            <button type="button" className={"cmp-sel-btn" + (value ? " on" : "") + (error ? " erro" : "")} onClick={onClick}
              aria-haspopup="menu" aria-expanded={open} aria-labelledby={rotId + " " + rotId + "-v"}
              aria-invalid={error ? true : undefined} aria-describedby={nota ? notaId : undefined}>
              <span id={rotId + "-v"}>{atual.label}</span>
              {I.chevDown && React.createElement(I.chevDown, { size: 12 })}
            </button>}
          items={options.map((o) => ({ id: o.value || "vazio", label: o.label, icon: marca(o.value === value), onSelect: () => onChange(o.value) }))} />}
      {nota && <span id={notaId} className={"cmp-sel-nota" + (error ? " erro" : "")}>{nota}</span>}
    </div>
  );
}

window.CmpSelect = CmpSelect;
})();

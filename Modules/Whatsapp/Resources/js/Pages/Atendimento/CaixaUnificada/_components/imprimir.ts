// Imprime só um pedaço da tela, inteiro. Dentro de uma janela com rolagem o navegador imprimia apenas o que
// estava à vista; aqui o conteúdo vai para um quadro à parte, sem altura limitada.
export function imprimir(elemento: HTMLElement | null, titulo: string): void {
  if (!elemento) return;
  const copia = elemento.cloneNode(true) as HTMLElement;
  copia.querySelectorAll('button').forEach(b => b.remove());
  const quadro = document.createElement('iframe');
  quadro.setAttribute('aria-hidden', 'true');
  quadro.dataset.testid = 'quadro-de-impressao';
  quadro.style.cssText = 'position:fixed;width:0;height:0;border:0';
  const cabeca = document.createElement('title');
  cabeca.textContent = titulo;
  quadro.srcdoc = `<!doctype html><html lang="pt-BR"><head>${cabeca.outerHTML}<style>body{font:13px system-ui,sans-serif;margin:24px}small{display:block;margin-top:8px}span{white-space:pre-wrap;overflow-wrap:anywhere}ul{list-style:none;padding:0}</style></head><body>${copia.innerHTML}</body></html>`;
  quadro.onload = () => {
    quadro.contentWindow?.addEventListener('afterprint', () => quadro.remove());
    quadro.contentWindow?.print();
  };
  document.body.appendChild(quadro);
}

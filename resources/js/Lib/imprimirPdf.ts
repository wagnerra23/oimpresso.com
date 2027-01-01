// Manda um PDF do próprio sistema para a impressora, sem abrir outra aba.
//
// O PDF vem como blob para um iframe fora da vista (sem visibility:hidden: o Chromium imprime em branco) e quem chama o
// print é a página de fora, como em printSaleReceipt.ts. Se o navegador não deixar, a promessa falha e quem chamou
// mostra o botão de sempre.
const ID = 'imprimir-pdf-iframe';

export async function imprimirPdf(url: string): Promise<void> {
  const resposta = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/pdf' } });
  const tipo = resposta.headers.get('Content-Type') ?? '';
  if (!resposta.ok || !tipo.includes('pdf')) throw new Error('O papel não veio.');
  const endereco = URL.createObjectURL(await resposta.blob());

  document.getElementById(ID)?.remove();
  const quadro = document.createElement('iframe');
  quadro.id = ID;
  quadro.title = 'Impressão';
  quadro.setAttribute('aria-hidden', 'true');
  Object.assign(quadro.style, { position: 'fixed', right: '0', bottom: '0', width: '0', height: '0', border: '0' });

  await new Promise<void>((pronto, falhou) => {
    quadro.addEventListener('load', () => {
      try {
        if (!quadro.contentWindow) throw new Error('sem janela');
        quadro.contentWindow.focus();
        quadro.contentWindow.print();
        // Não há sinal de que a janela de impressão fechou: limpa com folga.
        setTimeout(() => {
          quadro.remove();
          URL.revokeObjectURL(endereco);
        }, 60_000);
        pronto();
      } catch {
        quadro.remove();
        URL.revokeObjectURL(endereco);
        falhou(new Error('O navegador não deixou imprimir.'));
      }
    }, { once: true });
    quadro.src = endereco;
    document.body.appendChild(quadro);
  });
}

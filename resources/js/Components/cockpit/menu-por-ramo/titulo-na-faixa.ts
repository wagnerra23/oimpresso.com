// Menu por ramo na tela antiga (ADR 0511, UC-SHELL-26): o título dela na faixa do alto.
import { CABE_NO_CELULAR, type TituloDaTela } from './menu';

/** O lugar em preto e a aba em cinza, como nas telas novas; no celular, o nome comprido fica só com a aba. */
function nomeDaTela({ title, suffix = '' }: TituloDaTela): Node[] {
  if (!suffix) return [document.createTextNode(title)];
  const [traco, nome] = suffix.startsWith(' · ') ? [' · ', suffix.slice(3)] : ['', suffix];
  const parte = (classe: string, texto: string) => Object.assign(document.createElement('span'), { className: classe, textContent: texto });
  const comprido = title.length + suffix.length > CABE_NO_CELULAR ? ' sai-no-celular' : '';
  return [parte(`lugar-do-titulo${comprido}`, title + traco), parte('aba-do-titulo', nome)];
}

/**
 * O título da tela antiga sobe para a faixa clara do alto, na linha das abas, e fala o nome da aba, como nas telas novas.
 * O que a tela põe no título e muda (número da venda, ajuda) vai junto; a frase fixa que só o repetia ("Painel") sai.
 */
export function tituloNaFaixa(aba: TituloDaTela | undefined): void {
  const h1 = document.querySelector<HTMLElement>('.content-header h1');
  const faixa = document.querySelector('.cabecalho-antigo > div > div');
  const secao = h1?.closest<HTMLElement>('.content-header');
  if (!h1 || !faixa || !secao) return;
  const texto = [...h1.childNodes].find((n) => n.nodeType === Node.TEXT_NODE && n.textContent?.trim());
  if (aba && texto) {
    texto.replaceWith(...nomeDaTela(aba), ' ');
    h1.querySelectorAll(':scope > small').forEach((s) => { if (s.childElementCount === 0) s.remove(); });
  }
  // No papel a faixa não sai: a tela que imprimia o título segue imprimindo.
  if (!secao.classList.contains('no-print')) {
    const doPapel = h1.cloneNode(true) as HTMLElement;
    doPapel.querySelectorAll('[id]').forEach((e) => e.removeAttribute('id'));
    doPapel.removeAttribute('id');
    doPapel.classList.add('visible-print-block');
    secao.prepend(doPapel);
  }
  h1.classList.add('titulo-na-faixa');
  faixa.prepend(h1);
  if (!secao.querySelector('a, button, input, select, img, form, p, ol, ul, .btn')) secao.classList.add('secao-sem-titulo');
}

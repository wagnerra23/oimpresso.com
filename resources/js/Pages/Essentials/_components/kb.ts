// Tipo de nó da Base de conhecimento e o rótulo que a tela mostra.
export type TipoKb = 'knowledge_base' | 'section' | 'article';

export const rotuloTipoKb = (t: TipoKb): string => (t === 'knowledge_base' ? 'Livro' : t === 'section' ? 'Seção' : 'Artigo');

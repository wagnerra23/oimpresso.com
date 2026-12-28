// Tabela simples das telas da loja: rola para o lado dentro dela no celular, e não a página.
import type { ReactNode } from 'react';

export interface Coluna<T> { titulo: string; ver: (linha: T) => ReactNode; numero?: boolean }

export default function Tabela<T>({ legenda, colunas, linhas, chave }: { legenda: string; colunas: Coluna<T>[]; linhas: T[]; chave: (linha: T, i: number) => string | number }) {
  return (
    <div className="overflow-x-auto rounded-lg border">
      <table className="w-full text-[12.5px]">
        <caption className="sr-only">{legenda}</caption>
        <thead className="bg-muted text-[10px] uppercase leading-[1.2] tracking-[.05em] text-muted-foreground">
          <tr>{colunas.map((c) => <th key={c.titulo} scope="col" className={`px-[10px] py-[7px] font-semibold ${c.numero ? 'text-right' : 'text-left'}`}>{c.titulo}</th>)}</tr>
        </thead>
        <tbody>
          {linhas.map((l, i) => (
            <tr key={chave(l, i)} className="border-t">
              {colunas.map((c) => <td key={c.titulo} className={`px-[10px] py-[5px] ${c.numero ? 'text-right font-mono text-xs tabular-nums whitespace-nowrap' : ''}`}>{c.ver(l)}</td>)}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

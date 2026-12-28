// Levar as tarefas para uma planilha e trazer as que já estavam em outro lugar.
import { useRef } from 'react';
import { useAcao } from '../../Desenvolvimento/_components/comum';

export default function PlanilhaDaLista({ pode }: { pode: boolean }) {
  const { agir, indo } = useAcao(['tasks', 'kpis']);
  const arquivo = useRef<HTMLInputElement>(null);
  const trazer = (f: File | undefined) => {
    if (!f) return;
    const corpo = new FormData();
    corpo.append('arquivo', f);
    void agir('/forja/tarefas/planilha', corpo);
  };
  return (
    <>
      <a className="fj-gb-btn" href="/forja/tarefas/planilha" download>baixar planilha</a>
      {pode && (
        <>
          <button type="button" className="fj-gb-btn" disabled={indo} onClick={() => arquivo.current?.click()} title="CSV com as colunas da planilha que se baixa aqui">{indo ? 'trazendo…' : 'trazer planilha'}</button>
          <input ref={arquivo} type="file" accept=".csv,text/csv" className="sr-only" tabIndex={-1} aria-label="Planilha de tarefas" onChange={(e) => { trazer(e.target.files?.[0]); e.target.value = ''; }} />
        </>
      )}
    </>
  );
}

// Aviso da consulta dos relatórios (par do `useCarregando`): anuncia "Atualizando…" para leitor de tela
// e, quando a consulta falha, mostra o erro com o próximo passo e o botão "Tentar de novo".
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import type { EstadoDaConsulta as Estado } from './useCarregando';

export function EstadoDaConsulta({ carregando, falhou, tentarDeNovo }: Estado) {
  return (
    <>
      <p role="status" aria-live="polite" className="sr-only">{carregando ? 'Atualizando o relatório…' : ''}</p>
      {falhou && !carregando ? (
        <Alert variant="destructive" data-contract="erro-consulta">
          <AlertTitle>Não deu para atualizar o relatório</AlertTitle>
          <AlertDescription>
            <p>Os números na tela são da consulta anterior. Confira a conexão e tente de novo.</p>
            <Button type="button" size="sm" variant="outline" className="mt-2" onClick={tentarDeNovo}>Tentar de novo</Button>
          </AlertDescription>
        </Alert>
      ) : null}
    </>
  );
}

/** Linha de tabela vazia com o próximo passo (o que mudar no filtro para achar algo). */
export function LinhaVazia({ colSpan, texto, dica = 'Tente um período maior ou tire algum filtro.' }: { colSpan: number; texto: string; dica?: string }) {
  return (
    <tr>
      <td colSpan={colSpan} className="px-3 py-6 text-center text-muted-foreground">
        <span className="block font-medium text-foreground">{texto}</span>
        <span className="mt-1 block text-xs">{dica}</span>
      </td>
    </tr>
  );
}

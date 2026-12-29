// Resultado de um trabalho longo do gerente (US-FORJA-017, onda C), dentro do detalhe da tarefa.
// Ordem: uma frase com a resposta primeiro, depois as tabelas (cada uma veio de uma leitura dos
// dados da empresa) e de onde veio cada número. Os números da frase foram conferidos contra o que
// as leituras devolveram: se a IA citou número que não veio de nenhuma leitura, fica a frase da regra.
//
// Nada se aprova aqui: o que o trabalho sugeriu virou cartão de proposta no motor (o dono decide
// lá, vendo a mensagem exata). O único botão é "Cancelar este trabalho", com confirmação (só o dono, no servidor).

import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Box, Inline, Stack } from '@/Components/layout';

export type TabelaDoTrabalhoLongo = { titulo: string; colunas: string[]; linhas: string[][] };

export type RelatorioDoTrabalhoLongo = {
  frase: string;
  tabelas: TabelaDoTrabalhoLongo[];
  origens: { passo: string; ferramenta: string; de_onde: string; resumo: string; parametros: string }[];
  numeros: { numero: string; de: string }[];
  redigido_por: 'ia' | 'regra' | string;
  barrado: boolean;
  parcial: boolean;
  propostas: { cartoes: number[]; conta: Record<string, number> } | null;
};

export type TrabalhoLongoNaTela = {
  relatorio: RelatorioDoTrabalhoLongo | null;
  cancelado: boolean;
  pode_cancelar: boolean;
  // A última leitura, para o "ao vivo" do detalhe na tela única da Jana (null sem leitura ou feita).
  ao_vivo?: { onde: string; linhas: [string, string][]; lendo: boolean } | null;
};

const MAX_LINHAS = 20;

function Tabela({ t }: { t: TabelaDoTrabalhoLongo }) {
  return (
    <Stack gap={1}>
      <span className="text-xs text-muted-foreground">{t.titulo}</span>
      <div className="overflow-x-auto">
        <table data-testid="trabalho-longo-tabela" className="w-full text-left text-xs">
          <thead className="text-muted-foreground">
            <tr>
              {t.colunas.map((c) => (
                <th key={c} className="py-1 pr-2 font-normal">
                  {c}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {t.linhas.slice(0, MAX_LINHAS).map((l, i) => (
              <tr key={i} className="border-t">
                {l.map((v, j) => (
                  <td key={j} className="py-1 pr-2">
                    {v}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {t.linhas.length > MAX_LINHAS && (
        <span className="text-xs text-muted-foreground">Mostrando {MAX_LINHAS} de {t.linhas.length} linhas.</span>
      )}
    </Stack>
  );
}

export default function ResultadoDoTrabalhoLongo({ tarefa }: { tarefa: { id: number; trabalho_longo?: TrabalhoLongoNaTela | null } }) {
  const [enviando, setEnviando] = useState(false);
  const [confirmar, setConfirmar] = useState(false);
  const longo = tarefa.trabalho_longo ?? null;
  if (!longo) return null;
  const r = longo.relatorio;
  const cartoes = r?.propostas?.cartoes ?? [];

  const cancelar = () => {
    setConfirmar(false);
    setEnviando(true);
    router.post(
      `/forja/motor/gerente/trabalhos/${tarefa.id}/cancelar`,
      {},
      { preserveScroll: true, preserveState: true, onFinish: () => setEnviando(false) },
    );
  };

  return (
    <section data-contract="detalhe-trabalho-longo">
      <Stack gap={3}>
        <Inline gap={2} wrap>
          <h3 className="text-xs font-semibold uppercase text-muted-foreground">Resultado</h3>
          {r?.parcial && <Badge variant="warning">Parcial</Badge>}
          {longo.cancelado && <Badge variant="neutral">Cancelado</Badge>}
        </Inline>

        {!r ? (
          <p className="text-xs text-muted-foreground">
            {longo.cancelado ? 'Cancelado antes de ler algum dado.' : 'O gerente está trabalhando. O resultado aparece aqui.'}
          </p>
        ) : (
          <>
            <Box p={3} rounded="md" border>
              <p data-testid="trabalho-longo-frase" className="whitespace-pre-line font-medium">
                {r.frase}
              </p>
            </Box>

            {r.tabelas.map((t, i) => (
              <Tabela key={i} t={t} />
            ))}

            {cartoes.length > 0 && (
              <p className="text-xs text-muted-foreground">
                {cartoes.length === 1 ? 'Montei 1 cartão de proposta' : `Montei ${cartoes.length} cartões de proposta`} na lista do
                motor. Nada sai sem o seu sim.
              </p>
            )}

            <details data-contract="trabalho-longo-origem" className="text-xs">
              <summary className="cursor-pointer text-muted-foreground">De onde veio cada número</summary>
              <Stack gap={2} className="pt-2">
                {r.numeros.length > 0 && (
                  <ul className="list-disc pl-4">
                    {r.numeros.map((n, i) => (
                      <li key={i}>
                        <span className="font-medium">{n.numero}</span>: {n.de}
                      </li>
                    ))}
                  </ul>
                )}
                {r.origens.map((o, i) => (
                  <Stack key={i} gap={0}>
                    <span className="font-medium">{o.passo}</span>
                    <span className="text-muted-foreground">{o.de_onde}</span>
                    {o.parametros && <span className="text-muted-foreground">Com: {o.parametros}</span>}
                  </Stack>
                ))}
                <span className="text-muted-foreground">
                  {r.redigido_por === 'dono'
                    ? 'Corrigido por você; os números mudados à mão não foram conferidos de novo com os dados.'
                    : r.redigido_por === 'conversa'
                    ? 'Montado pela Jana na conversa, com o que ela leu ali; guardado como ela respondeu.'
                    : r.redigido_por === 'ia'
                    ? 'Frase escrita pela IA; cada número foi conferido com os dados lidos.'
                    : r.barrado
                      ? 'A IA citou um número que não veio dos dados: ficou a frase montada pela regra.'
                      : 'Frase montada pela regra, com os números dos dados lidos.'}
                </span>
              </Stack>
            </details>
          </>
        )}

        {longo.pode_cancelar && (
          <Inline gap={2}>
            <Button size="sm" variant="ghost" disabled={enviando} onClick={() => setConfirmar(true)}>
              Cancelar este trabalho
            </Button>
          </Inline>
        )}

        <AlertDialog open={confirmar} onOpenChange={setConfirmar}>
          <AlertDialogContent>
            <AlertDialogHeader>
              <AlertDialogTitle>Cancelar este trabalho?</AlertDialogTitle>
              <AlertDialogDescription>
                O gerente para de ler e de propor. Cartões que ele já montou continuam na sua lista para você decidir.
              </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
              <AlertDialogCancel>Voltar</AlertDialogCancel>
              <AlertDialogAction onClick={cancelar}>Cancelar o trabalho</AlertDialogAction>
            </AlertDialogFooter>
          </AlertDialogContent>
        </AlertDialog>
      </Stack>
    </section>
  );
}

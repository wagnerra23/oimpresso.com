// US-ESTOQUE-010: o que se faz com a ordem no meio da produção, cada ação só na empresa que ligou a regra dela:
//  · terminar uma parte: o que está pronto entra no estoque e o resto continua em rascunho;
//  · trocar um insumo só nesta ordem, sem mudar a receita;
//  · reabrir a ordem finalizada (US-ESTOQUE-007).
// E o previsto pela receita da época contra o que a ordem usou.

import { useState } from 'react';
import { ArrowLeftRight } from 'lucide-react';
import { toast } from 'sonner';
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import { FieldError } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Stack } from '@/Components/layout/stack';
import EscolherVariacao, { type VariacaoEscolhida } from '@/Components/shared/EscolherVariacao';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';
import { pedir } from '@/Lib/pedir';
import { fmt, num } from '../_lib/formato';
import { BOTAO_PRIMARIO, BOTAO_SECUNDARIO, SecaoGaveta } from './Gaveta';

export interface AcoesDaOrdem {
  andamento: boolean;
  reabrir: boolean;
  /** Imprimir a etiqueta do preparo (US-ESTOQUE-050). */
  etiqueta?: boolean;
}

export interface PrevistoDaOrdem {
  versao: number;
  insumos: { variation_id: number; nome: string; previsto: number; realizado: number; /** Em dinheiro; nulo para quem não vê custo. */ diferenca_custo?: number | null }[];
}

/** Envia a ação; `feito` só roda quando o servidor aceitou. Devolve a mensagem de erro, ou nulo. */
async function enviar(url: string, corpo: Record<string, unknown>, feito: () => void): Promise<string | null> {
  try {
    const r = await pedir<{ success: boolean | number; msg: string }>(url, corpo);
    if (!r.success) return r.msg;
    toast.success(r.msg);
    feito();
    return null;
  } catch (e) {
    return (e as Error).message;
  }
}

interface PropsConfirmar {
  titulo: string;
  texto: string;
  acao: string;
  gatilho: React.ReactNode;
  rotuloDoGatilho?: string;
  classe?: string;
  children?: React.ReactNode;
  /** Devolve o erro a mostrar, ou nulo quando deu certo. */
  onConfirmar: () => Promise<string | null>;
}

function Confirmar({ titulo, texto, acao, gatilho, rotuloDoGatilho, classe, children, onConfirmar }: PropsConfirmar) {
  const [aberto, setAberto] = useState(false);
  const [indo, setIndo] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  const confirmar = async () => {
    setIndo(true);
    const e = await onConfirmar();
    setIndo(false);
    setErro(e);
    if (!e) setAberto(false);
  };

  return (
    <>
      <Button type="button" variant={classe ? 'outline' : 'ghost'} size={classe ? 'default' : 'sm'} className={classe} aria-label={rotuloDoGatilho} onClick={() => { setErro(null); setAberto(true); }}>
        {gatilho}
      </Button>
      <AlertDialog open={aberto} onOpenChange={setAberto}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{titulo}</AlertDialogTitle>
            <AlertDialogDescription>{texto}</AlertDialogDescription>
          </AlertDialogHeader>
          {children}
          <FieldError>{erro}</FieldError>
          <AlertDialogFooter>
            <AlertDialogCancel>Voltar</AlertDialogCancel>
            <Button type="button" disabled={indo} onClick={confirmar}>{acao}</Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

interface PropsTerminar {
  ordemId: number;
  quantidade: number;
  unidade: string;
  onFeito: () => void;
}

export function TerminarParte({ ordemId, quantidade, unidade, onFeito }: PropsTerminar) {
  const [prontas, setProntas] = useState('');
  const n = parseDecimalPtBR(prontas);
  return (
    <Confirmar
      titulo="Terminar uma parte da ordem"
      texto="O que está pronto entra no estoque, com os insumos e o custo dessa parte. O resto continua em rascunho."
      acao="Terminar"
      gatilho="Terminar parte"
      classe={BOTAO_SECUNDARIO}
      onConfirmar={async () => {
        if (!(n > 0) || n > quantidade) return `Informe um número maior que zero e até ${num(quantidade, 2)}.`;
        return enviar(`/manufacturing/production/${ordemId}/terminar-parte`, { quantidade: n }, onFeito);
      }}
    >
      <div>
        <Label htmlFor="prontas">Quantas já estão prontas{unidade ? ` (${unidade})` : ''}</Label>
        <Input id="prontas" className="mt-1" inputMode="decimal" value={prontas} onChange={(e) => setProntas(e.target.value)} placeholder={`de ${num(quantidade, 2)}`} />
      </div>
    </Confirmar>
  );
}

interface PropsTrocar {
  ordemId: number;
  linha: { id: number; nome: string };
  onFeito: () => void;
}

export function TrocarInsumo({ ordemId, linha, onFeito }: PropsTrocar) {
  const [novo, setNovo] = useState<VariacaoEscolhida | null>(null);
  const [quantidade, setQuantidade] = useState('');
  return (
    <Confirmar
      titulo={`Trocar ${linha.nome}`}
      texto="A troca vale só para esta ordem. A receita continua como está."
      acao="Trocar"
      gatilho={<ArrowLeftRight size={13} aria-hidden />}
      rotuloDoGatilho={`Trocar ${linha.nome}`}
      onConfirmar={async () => {
        const n = parseDecimalPtBR(quantidade);
        if (!novo) return 'Escolha o insumo que entra no lugar.';
        if (!(n > 0)) return 'Informe a quantidade do novo insumo.';
        return enviar(`/manufacturing/production/${ordemId}/trocar-insumo`, { linha_id: linha.id, variation_id: novo.variation_id, quantidade: n }, onFeito);
      }}
    >
      <Stack gap={3}>
        {novo ? <p className="text-sm font-medium">{novo.nome}</p> : <EscolherVariacao rotulo="Insumo que entra no lugar" onEscolher={setNovo} />}
        <div>
          <Label htmlFor="qtd-novo-insumo">Quantidade para a ordem toda, na unidade do estoque</Label>
          <Input id="qtd-novo-insumo" className="mt-1" inputMode="decimal" value={quantidade} onChange={(e) => setQuantidade(e.target.value)} />
        </div>
      </Stack>
    </Confirmar>
  );
}

export function ReabrirOrdem({ ordemId, onFeito }: { ordemId: number; onFeito: () => void }) {
  return (
    <Confirmar
      titulo="Reabrir a ordem?"
      texto="O produto sai do estoque, os insumos voltam, e a ordem vira rascunho para ser corrigida."
      acao="Reabrir"
      gatilho="Reabrir ordem"
      classe={BOTAO_PRIMARIO}
      onConfirmar={() => enviar(`/manufacturing/production/${ordemId}/reabrir`, {}, onFeito)}
    />
  );
}

/** Só aparece em ordem que guardou a versão da receita. */
export function PrevistoRealizado({ previsto }: { previsto: PrevistoDaOrdem }) {
  const custos = previsto.insumos.map((i) => i.diferenca_custo).filter((v): v is number => typeof v === 'number');
  const total = custos.reduce((s, v) => s + v, 0);
  return (
    <SecaoGaveta titulo={`Previsto e usado (receita versão ${previsto.versao})`}>
      <div className="mfg-grp">
        {previsto.insumos.map((i) => {
          const dif = i.realizado - i.previsto;
          return (
            <div className="mfg-ing" key={i.variation_id}>
              <span className="n">{i.nome}</span>
              <span className="m">{num(i.previsto, 3)}</span>
              <span className="m">{num(i.realizado, 3)}</span>
              <span className="m tot">{Math.abs(dif) < 0.0005 ? 'igual' : `${num(Math.abs(dif), 3)} a ${dif > 0 ? 'mais' : 'menos'}`}
                {typeof i.diferenca_custo === 'number' && Math.abs(i.diferenca_custo) >= 0.005 ? ` (${fmt(Math.abs(i.diferenca_custo))})` : ''}
              </span>
            </div>
          );
        })}
      </div>
      {Math.abs(total) >= 0.005 ? <p>A ordem gastou {fmt(Math.abs(total))} {total > 0 ? 'a mais' : 'a menos'} que a receita previa.</p> : null}
    </SecaoGaveta>
  );
}

import { useState } from 'react';
import { toast } from 'sonner';
import { Copy, Sparkles } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import { CRM_BOTAO, CrmCartao, CrmPilula } from '../../_components/CrmBlocos';
import { crmJson } from '../../_components/crmJson';
import { copiar, dataHora, useEnviar } from '../../_components/vendasUtil';
import type { Ajuda, EtapaDoNegocio, Evento, Roteiro } from './tipos';

const PEDIDOS = [['resumo', 'Resumir'], ['mensagem', 'Escrever mensagem'], ['proposta', 'Rascunhar proposta']] as const;

/** Nota com os sinais que a formaram, chance pelo histórico da empresa e texto pronto para copiar. Nada é enviado. */
export function AjudaParaVender({ negocioId, ajuda, aberto, comIa, podeEditar }: { negocioId: number; ajuda: Ajuda; aberto: boolean; comIa: boolean; podeEditar: boolean }) {
  const [texto, setTexto] = useState(ajuda.mensagem);
  const [pedindo, setPedindo] = useState<string | null>(null);
  const pedir = async (pedido: string) => {
    setPedindo(pedido);
    const r = await crmJson<{ texto: string }>(`/crm/negocios/${negocioId}/ia`, 'POST', { pedido });
    setPedindo(null);
    if (r.ok && r.dados) setTexto(r.dados.texto);
    else toast.error(r.msg ?? 'A IA não respondeu. Tente de novo.');
  };
  return (
    <CrmCartao data-contract="negocio-ajuda" titulo="Para o próximo contato">
      <Stack gap={3}>
        <Inline gap={2} wrap>
          {aberto && <CrmPilula tom={ajuda.nota.nota >= 60 ? 'ok' : ajuda.nota.nota >= 30 ? 'warn' : 'mute'}>Interesse {ajuda.nota.nota} de 100</CrmPilula>}
          {ajuda.chance && <CrmPilula tom="info">{ajuda.chance.chance_pct}% fecham a partir daqui, em {ajuda.chance.casos} casos</CrmPilula>}
        </Inline>
        {aberto && ajuda.nota.motivos.length > 0 && <p className="m-0 text-xs text-muted-foreground">Conta a favor: {ajuda.nota.motivos.join(', ').toLowerCase()}.</p>}
        <Textarea aria-label="Texto para o cliente" rows={5} value={texto} onChange={(e) => setTexto(e.target.value)} />
        <Inline gap={2} wrap>
          <Button variant="outline" size="sm" className={CRM_BOTAO} disabled={!texto.trim()} onClick={() => copiar(texto, 'Texto copiado.')}><Copy aria-hidden /> Copiar</Button>
          {comIa && podeEditar && PEDIDOS.map(([p, r]) => (
            <Button key={p} variant="ghost" size="sm" className={CRM_BOTAO} disabled={pedindo !== null} onClick={() => pedir(p)}><Sparkles aria-hidden /> {pedindo === p ? 'Escrevendo…' : r}</Button>
          ))}
        </Inline>
        {comIa && <p className="m-0 text-xs text-muted-foreground">A IA escreve rascunho. Confira antes de mandar.</p>}
      </Stack>
    </CrmCartao>
  );
}

/** Aparece enquanto há demonstração marcada: o que mostrar e o que não prometer para o ramo deste cliente. */
export function RoteiroDaDemonstracao({ r }: { r: Roteiro }) {
  return (
    <CrmCartao data-contract="negocio-roteiro" titulo="Roteiro da demonstração">
      {r.mostrar.length > 0 && <><h4 className="m-0 mb-1 text-sm font-semibold">Mostrar</h4><ol className="m-0 mb-3 list-decimal pl-5 text-sm">{r.mostrar.map((t) => <li key={t} className="py-0.5">{t}</li>)}</ol></>}
      {r.nao_prometer.length > 0 && <><h4 className="m-0 mb-1 text-sm font-semibold">Não prometer</h4><ul className="m-0 list-disc pl-5 text-sm">{r.nao_prometer.map((t) => <li key={t} className="py-0.5">{t}</li>)}</ul></>}
    </CrmCartao>
  );
}

export function HistoriaDoNegocio({ negocioId, historia, etapas, podeEditar }: { negocioId: number; historia: Evento[]; etapas: EtapaDoNegocio[]; podeEditar: boolean }) {
  const [quantos, setQuantos] = useState(15);
  const [nota, setNota] = useState('');
  const { ocupado, enviar } = useEnviar();
  const nome = (id: unknown) => etapas.find((e) => e.id === id)?.rotulo ?? String(id ?? '');
  const detalhe = (e: Evento) => {
    const d = e.dados;
    if (!d || d.de === undefined || d.para === undefined || typeof d.de === 'object' || typeof d.para === 'object') return '';
    return e.tipo === 'etapa' ? `: de ${nome(d.de)} para ${nome(d.para)}` : '';
  };
  return (
    <CrmCartao data-contract="negocio-historia" titulo="História" nota={`${historia.length} ${historia.length === 1 ? 'registro' : 'registros'}`}>
      {podeEditar && (
        <Stack gap={2} className="mb-4" data-contract="negocio-anotar">
          <Textarea aria-label="Anotação" rows={2} maxLength={1000} placeholder="O que ficou combinado, o que você notou…" value={nota} onChange={(e) => setNota(e.target.value)} />
          <Button size="sm" className={`${CRM_BOTAO} self-end`} disabled={ocupado || !nota.trim()} onClick={() => enviar('post', `/crm/negocios/${negocioId}/anotacoes`, { texto: nota.trim() }, () => setNota(''))}>{ocupado ? 'Anotando…' : 'Anotar'}</Button>
        </Stack>
      )}
      <ol className="m-0 list-none border-l border-border p-0 pl-4">
        {historia.slice(0, quantos).map((e, i) => (
          <li key={`${e.quando}-${i}`} className="relative pb-3 text-sm before:absolute before:-left-[19px] before:top-1.5 before:size-1.5 before:rounded-full before:bg-muted-foreground">
            <span className={e.tipo === 'nota' ? 'whitespace-pre-line' : undefined}>{e.texto}{detalhe(e)}</span>
            {!!e.mudancas?.length && (
              <ul className="m-0 mt-1 list-none p-0 text-xs text-muted-foreground">
                {e.mudancas.map((m) => <li key={m.campo} className="break-words">{m.campo}: <span className="line-through">{m.de}</span> <span aria-hidden>→</span><span className="sr-only"> virou </span> <span className="text-foreground">{m.para}</span></li>)}
              </ul>
            )}
            <span className="block text-xs text-muted-foreground">{dataHora(e.quando)}{e.quem ? ` · ${e.quem}` : ''}</span>
          </li>
        ))}
      </ol>
      {historia.length > quantos && <Button variant="ghost" size="sm" className={CRM_BOTAO} onClick={() => setQuantos((q) => q + 30)}>Ver mais</Button>}
    </CrmCartao>
  );
}

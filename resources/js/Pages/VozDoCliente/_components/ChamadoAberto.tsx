// O chamado aberto à direita da fila: o relato, a conversa, o que dá para fazer e os dados.
// Sem visita Inertia aqui dentro: a Equipe mostra o mesmo relato pela tarefa (RelatoDaTarefa).

import type { ReactNode } from 'react';
import { ExternalLink } from 'lucide-react';
import { Grid, Inline } from '@/Components/layout';
import FotosDoChamado from '@/Components/shared/FotosDoChamado';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { caminhoInterno } from '@/Lib/caminho-interno';
import { andamento, fimDe, fmtQuando, idade, juntar, textoDoMovimento, URGENTE, type Chamado } from './chamado';

const TIPO: Record<string, string> = { sugestao: 'Sugestão', elogio: 'Elogio' };
const CANAL: Record<string, string> = { whatsapp: 'WhatsApp', web_form: 'Formulário por link' };
const BOM = ['Resolvido', 'Respondido', 'Era uma dúvida'];

export function Selos({ c }: { c: Chamado }) {
  return (
    <>
      {c.modulo && <Badge variant="outline">{c.modulo}</Badge>}
      {c.tipo && TIPO[c.tipo] && <Badge variant="outline">{TIPO[c.tipo]}</Badge>}
      {c.status === 'closed'
        ? <Badge variant={BOM.includes(fimDe(c)) ? 'success' : 'neutral'} dot>{fimDe(c)}</Badge>
        : c.vez === 'pessoa' ? <Badge variant="neutral" dot>Esperando quem relatou</Badge>
        : c.vez === 'equipe' ? <Badge variant="info" dot>Quem relatou respondeu</Badge>
        : c.status === 'triaged' ? <Badge variant={c.espera_decisao ? 'warning' : 'info'} dot>{andamento(c)}</Badge>
        : null}
      {c.responder_ate && (new Date(c.responder_ate).getTime() < Date.now()
        ? <Badge variant="danger" dot>Era para responder até {fmtQuando(c.responder_ate)}</Badge>
        : <Badge variant="neutral">Responder até {fmtQuando(c.responder_ate)}</Badge>)}
      {c.status === 'pending' && (c.severidade ?? 0) >= URGENTE && <Badge variant="danger" dot>Não consegue trabalhar</Badge>}
    </>
  );
}

function Dado({ rotulo, children }: { rotulo: string; children: ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="text-xs text-muted-foreground">{rotulo}</dt>
      <dd className="mt-0.5 break-words text-sm">{children}</dd>
    </div>
  );
}

function Bloco({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <section aria-label={titulo} className="space-y-1 rounded-md bg-muted p-4 text-sm">
      <h3 className="text-xs font-medium text-muted-foreground">{titulo}</h3>
      {children}
    </section>
  );
}

/** Relato, fotos e conversa: o que a Equipe também lê na tarefa. */
export function Relato({ c }: { c: Chamado }) {
  const maisAntigoPrimeiro = [...c.historico].reverse();
  const conversa = maisAntigoPrimeiro.filter((m) => m.acao === 'perguntou' || m.acao === 'respondeu');
  const volta = c.status !== 'closed' && c.historico.find((m) => m.acao === 'voltou');
  return (
    <>
      <p className="max-w-prose whitespace-pre-line break-words text-lg leading-relaxed">{c.texto}</p>
      {volta && <Bloco titulo="Quem relatou diz que ainda não resolveu"><p className="whitespace-pre-line break-words">{volta.motivo}</p></Bloco>}
      {c.status === 'closed' && c.resposta && <Bloco titulo="Resposta"><p className="whitespace-pre-line break-words">{c.resposta}</p></Bloco>}
      <FotosDoChamado fotos={c.fotos} />
      {conversa.length > 0 && (
        <Bloco titulo="Perguntas e respostas">
          {conversa.map((m) => (
            <p key={m.id} className="whitespace-pre-line break-words">
              <b>{m.acao === 'perguntou' ? 'Equipe' : (c.autor ?? 'Quem relatou')}:</b> {m.motivo}
            </p>
          ))}
        </Bloco>
      )}
    </>
  );
}

export default function ChamadoAberto({ c, todasEmpresas, acoes }: { c: Chamado; todasEmpresas: boolean; acoes: ReactNode }) {
  // `onde` vem do navegador de quem relatou: só caminho deste site vira link.
  const link = caminhoInterno(c.onde);
  return (
    <article aria-label={`Chamado ${c.id}`} className="space-y-6 p-6">
      <Inline gap={2} align="center" wrap>
        <h2 className="mr-1 text-sm font-semibold">Chamado {c.id}</h2>
        <Selos c={c} />
      </Inline>

      <Relato c={c} />
      {acoes}

      {c.historico.length > 0 && (
        <ol aria-label="Histórico" className="space-y-2 border-t pt-5">
          {c.historico.map((m) => (
            <li key={m.id} className="text-sm">
              <span className="break-words">{textoDoMovimento(m)}</span>
              <span className="block text-xs text-muted-foreground">{juntar([m.quem, fmtQuando(m.quando)])}</span>
            </li>
          ))}
        </ol>
      )}

      <Grid asChild gap={4} className="gap-x-6 border-t pt-5 sm:grid-cols-2">
        <dl>
          {todasEmpresas && <Dado rotulo="Empresa">{c.empresa || '—'}</Dado>}
          <Dado rotulo="Quem relatou">{c.autor || '—'}</Dado>
          {c.documento && <Dado rotulo="Pedido, OS ou nota">{c.documento}</Dado>}
          <Dado rotulo="Quando">
            <span className="tabular-nums">{fmtQuando(c.quando)}</span>
            <span className="text-muted-foreground"> · {idade(c.quando)}</span>
          </Dado>
          {c.canal && CANAL[c.canal] && <Dado rotulo="Entrou por">{CANAL[c.canal]}</Dado>}
          <Dado rotulo="Tela em que aconteceu">{c.tela || c.onde || '—'}</Dado>
        </dl>
      </Grid>

      {link && (
        <div>
          <Button asChild variant="outline" size="sm">
            <a href={link} target="_blank" rel="noopener noreferrer">
              Abrir esta tela <ExternalLink aria-hidden="true" />
            </a>
          </Button>
          {todasEmpresas && <p className="mt-2 text-xs text-muted-foreground">Abre na empresa em que você está, não na do cliente.</p>}
        </div>
      )}
    </article>
  );
}

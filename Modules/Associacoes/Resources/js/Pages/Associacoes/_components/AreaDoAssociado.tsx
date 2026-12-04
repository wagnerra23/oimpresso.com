// Área do associado no app e no navegador — C2 (US-ASSOC-027). Blocos que entram na página
// `Associacoes/Public/Membro` depois do PIN: carteirinha digital com QR conferível, laudo da equipe
// (só situação e quem assinou, nunca o texto), guia de direitos (Modules/Direitos) e documentos.
// Tudo vem pronto do servidor (PortalAssociadaController::areaDoAssociado); aqui só se mostra.
import { BookOpen, Check, ClipboardList, FileText, IdCard } from 'lucide-react';
import { cn } from '@/Lib/utils';

export interface CarteirinhaDigital {
  numero: string;
  nome: string;
  associacao: string;
  situacao: string;
  desde: string | null;
  codigo: string;
  conferir_url: string;
  /** data URI (SVG) do QR que abre a conferência. */
  qr: string | null;
}

export interface LaudoDaEquipe {
  situacao: 'em_secoes' | 'em_conclusao' | 'concluido';
  rotulo: string;
  concluido_em: string | null;
  profissoes: { rotulo: string; assinada: boolean }[];
}

export interface AreaDoAssociadoProps {
  carteirinha_digital: CarteirinhaDigital;
  laudo_equipe: LaudoDaEquipe | null;
  direitos: {
    guia: { chave: string; titulo: string; resumo: string; pontos: string[]; cuidado: string | null }[];
    leis: { nivel: string; numero: string; titulo: string }[];
  };
  documentos: { chave: string; titulo: string; entregue: boolean }[];
}

const dataBr = (iso: string | null | undefined) => (iso ? iso.split('-').reverse().join('/') : '—');

const NIVEL: Record<string, string> = { federal: 'Federal', estadual: 'Estadual', municipal: 'Da sua cidade' };

/** Carteirinha da associação no celular, com o QR que a associação confere. Não é a CIPF da FCEE. */
export function CarteirinhaNoCelular({ c }: { c: CarteirinhaDigital }) {
  return (
    <section className="flex flex-col gap-3" aria-labelledby="assoc-carteirinha-digital" data-contract="assoc-membro-carteirinha-digital">
      <h2 id="assoc-carteirinha-digital" className="flex items-center gap-2 text-lg font-semibold"><IdCard className="size-5" aria-hidden="true" />Carteirinha digital</h2>
      <div className="flex flex-col gap-4 rounded-lg bg-card p-5 shadow-md shadow-primary/5">
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-base">
          <dt className="text-muted-foreground">Nome</dt><dd className="font-semibold">{c.nome || '—'}</dd>
          <dt className="text-muted-foreground">Associação</dt><dd className="font-medium">{c.associacao || '—'}</dd>
          <dt className="text-muted-foreground">Número</dt><dd className="font-medium tabular-nums">{c.numero}</dd>
          <dt className="text-muted-foreground">Desde</dt><dd className="font-medium">{dataBr(c.desde)}</dd>
          <dt className="text-muted-foreground">Situação</dt><dd className="font-medium">{c.situacao === 'ativa' ? 'Ativa' : 'Desligada'}</dd>
        </dl>
        <div className="flex flex-col items-center gap-2">
          {c.qr
            ? <img src={c.qr} alt="QR para a associação conferir a carteirinha" className="size-44 rounded-md bg-white p-2" />
            : <p className="text-base text-muted-foreground">QR indisponível agora. Mostre o código abaixo.</p>}
          <p className="break-all text-center font-mono text-base text-muted-foreground" data-codigo={c.codigo}>{c.codigo}</p>
        </div>
        <p className="text-base text-muted-foreground">Mostre este QR quando pedirem. Quem ler vê se a carteirinha confere; o seu nome completo só aparece para a sua associação. Esta carteirinha não substitui a CIPF (a carteira oficial do estado para quem tem fibromialgia), que é emitida pela FCEE (a fundação do estado que cuida disso).</p>
      </div>
    </section>
  );
}

/** Situação do laudo biopsicossocial da equipe: só o andamento, nunca o que cada profissão escreveu. */
export function LaudoEquipe({ l }: { l: LaudoDaEquipe }) {
  return (
    <section className="flex flex-col gap-3" aria-labelledby="assoc-laudo-equipe" data-contract="assoc-membro-laudo-equipe">
      <h2 id="assoc-laudo-equipe" className="flex items-center gap-2 text-lg font-semibold"><ClipboardList className="size-5" aria-hidden="true" />Laudo da equipe</h2>
      <div className="rounded-lg bg-card p-5 shadow-md shadow-primary/5">
        <p className={cn('text-base font-semibold', l.situacao === 'concluido' && 'text-success-fg')}>{l.rotulo}</p>
        {l.concluido_em && <p className="mt-1 text-base text-muted-foreground">Concluído em {dataBr(l.concluido_em)}</p>}
        {l.profissoes.length > 0 && (
          <ul className="mt-3 flex flex-col gap-1.5">
            {l.profissoes.map((p) => (
              <li key={p.rotulo} className="flex items-center justify-between gap-3 text-base">
                <span>{p.rotulo}</span>
                <span className={cn('flex items-center gap-1 text-base', p.assinada ? 'text-success-fg' : 'text-muted-foreground')}>
                  {p.assinada ? <><Check className="size-3.5" aria-hidden="true" />Parte assinada</> : 'Em andamento'}
                </span>
              </li>
            ))}
          </ul>
        )}
        <p className="mt-3 text-base text-muted-foreground">O conteúdo do laudo fica com a equipe. Para receber uma cópia, peça à sua associação.</p>
      </div>
    </section>
  );
}

export function GuiaDeDireitos({ d }: { d: AreaDoAssociadoProps['direitos'] }) {
  if (d.guia.length === 0 && d.leis.length === 0) return null;
  return (
    <section className="flex flex-col gap-3" aria-labelledby="assoc-direitos" data-contract="assoc-membro-direitos">
      <h2 id="assoc-direitos" className="flex items-center gap-2 text-lg font-semibold"><BookOpen className="size-5" aria-hidden="true" />Meus direitos</h2>
      <div className="flex flex-col gap-2">
        {d.guia.map((s) => (
          <details key={s.chave} className="rounded-lg bg-card p-5 shadow-md shadow-primary/5">
            <summary className="min-h-11 cursor-pointer py-2 font-medium">{s.titulo}</summary>
            <p className="mt-2 text-base">{s.resumo}</p>
            {s.pontos.length > 0 && (
              <ul className="mt-2 list-disc pl-5 text-base text-muted-foreground">
                {s.pontos.map((p) => <li key={p}>{p}</li>)}
              </ul>
            )}
            {s.cuidado && <p className="mt-2 text-base font-medium">Cuidado: {s.cuidado}</p>}
          </details>
        ))}
      </div>
      {d.leis.length > 0 && (
        <ul className="flex flex-col gap-1.5 rounded-lg bg-card p-5 shadow-md shadow-primary/5 text-base">
          {d.leis.map((l) => (
            <li key={`${l.nivel}-${l.numero}`}><span className="text-muted-foreground">{NIVEL[l.nivel] ?? l.nivel} · </span>{l.numero} — {l.titulo}</li>
          ))}
        </ul>
      )}
      <p className="text-base text-muted-foreground">Conteúdo informativo. Não substitui orientação de advogado ou da Defensoria Pública (atendimento jurídico de graça).</p>
    </section>
  );
}

export function MeusDocumentos({ docs }: { docs: AreaDoAssociadoProps['documentos'] }) {
  return (
    <section className="flex flex-col gap-3" aria-labelledby="assoc-documentos" data-contract="assoc-membro-documentos">
      <h2 id="assoc-documentos" className="flex items-center gap-2 text-lg font-semibold"><FileText className="size-5" aria-hidden="true" />Meus documentos</h2>
      <ul className="flex flex-col gap-1.5 rounded-lg bg-card p-5 shadow-md shadow-primary/5 text-base">
        {docs.map((d) => (
          <li key={d.chave} className="flex items-center justify-between gap-3">
            <span>{d.titulo}</span>
            <span className={cn('text-base', d.entregue ? 'text-success-fg' : 'text-muted-foreground')}>{d.entregue ? 'Entregue' : 'Falta entregar'}</span>
          </li>
        ))}
      </ul>
    </section>
  );
}

export default function AreaDoAssociado({ area }: { area: AreaDoAssociadoProps }) {
  return (
    <>
      <CarteirinhaNoCelular c={area.carteirinha_digital} />
      {area.laudo_equipe && <LaudoEquipe l={area.laudo_equipe} />}
      <GuiaDeDireitos d={area.direitos} />
      <MeusDocumentos docs={area.documentos} />
    </>
  );
}

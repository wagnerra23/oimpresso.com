// Uma tarefa na lista (UC-PCTAR-01, 03 e 05). Concluir, trocar o prazo e trocar quem faz gravam daqui; o nome abre a tarefa ao lado.
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Inline } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { EscolherPessoa, Prazo } from './Campos';
import { depoisDaOs, dm, feita, nomes, type Pessoa, type Tarefa } from './tipos';

export interface Acoes {
  abrir: (id: number) => void;
  marcar: (t: Tarefa) => void;
  assumir: (t: Tarefa) => void;
  prazo: (t: Tarefa, dia: string) => void;
  passar: (t: Tarefa, para: number | null) => void;
}

interface Props { t: Tarefa; hoje: string; eu: number; pessoas: Pessoa[]; comOs: boolean; ocupada: boolean; acoes: Acoes }

export default function LinhaDaTarefa({ t, hoje, eu, pessoas, comOs, ocupada, acoes }: Props) {
  const tarde = depoisDaOs(t);
  const pronta = feita(t);
  const outros = t.pessoas.slice(1).map((p) => (p.id === eu ? 'você' : p.nome));
  return (
    <li className="grid grid-cols-[44px_minmax(0,1fr)_auto] items-center gap-x-2 gap-y-1 px-2 py-2 md:grid-cols-[44px_minmax(0,1fr)_220px_96px] md:gap-x-3" aria-busy={ocupada}>
      {t.pode.andar
        ? <label htmlFor={`pt-feita-${t.id}`} className="flex size-11 cursor-pointer items-center justify-center"><Checkbox id={`pt-feita-${t.id}`} checked={pronta} disabled={ocupada} onCheckedChange={() => acoes.marcar(t)} aria-label={`${pronta ? 'Reabrir' : 'Concluir'} ${t.titulo}`} /></label>
        : <span aria-hidden="true" />}
      <div className="min-w-0">
        <button type="button" onClick={() => acoes.abrir(t.id)}
          className={cn('min-h-11 rounded-sm text-left text-sm font-medium break-words hover:underline focus-visible:outline-2 focus-visible:outline-ring md:min-h-7', pronta && 'text-muted-foreground line-through')}>{t.titulo}</button>
        <Inline gap={2} wrap className="text-xs text-muted-foreground">
          {comOs && (t.os ? <a href={t.os.href} className="inline-flex min-h-11 min-w-0 items-center break-words text-primary hover:underline md:min-h-6"><span className="min-w-0"><span className="mono whitespace-nowrap">{t.os.numero}</span>{t.os.cliente && ` · ${t.os.cliente}`}</span></a>
            : <span>{t.os_oculta ? 'Em uma OS que você não pode abrir' : 'Sem OS'}</span>)}
          {t.situacao === 'in_progress' && <Badge variant="info">Em andamento</Badge>}
          {t.situacao === 'on_hold' && <Badge variant="warning">Parada</Badge>}
          {!pronta && t.prioridade === 'urgent' && <Badge variant="danger">Urgente</Badge>}
          {t.comentarios > 0 && <span>{t.comentarios === 1 ? '1 comentário' : `${t.comentarios} comentários`}</span>}
        </Inline>
        {tarde && <span className="block text-xs text-destructive-fg">Vence depois do prazo da OS, {dm(tarde)}</span>}
      </div>
      <div className="order-last col-span-2 col-start-2 min-w-0 text-xs text-muted-foreground md:order-none md:col-span-1 md:col-start-auto">
        {!pronta && t.pode.pessoas ? <><EscolherPessoa nome={`Responsável por ${t.titulo}`} valor={t.pessoas[0] ?? null} pessoas={pessoas.filter((p) => !t.pessoas.slice(1).some((x) => x.id === p.id))} vazio="Sem responsável" comNinguem ocupada={ocupada} aoEscolher={(id) => acoes.passar(t, id)} />
          {outros.length > 0 && <span className="mt-1 block">e {outros.join(', ')}</span>}</>
          : t.pode.assumir ? <Button size="sm" variant="outline" className="min-h-11 md:min-h-9" disabled={ocupada} aria-label={`Eu faço ${t.titulo}`} onClick={() => acoes.assumir(t)}>Eu faço</Button>
            : <span className="break-words">{nomes(t, eu).join(', ') || 'Sem responsável'}</span>}
      </div>
      <div className="justify-self-end">{pronta ? null : <Prazo t={t} hoje={hoje} aoMudar={(d) => acoes.prazo(t, d)} />}</div>
    </li>
  );
}

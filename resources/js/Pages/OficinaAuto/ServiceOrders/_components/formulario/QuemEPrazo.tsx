// Grupo "Quem faz e para quando": prazo, mecânico e box. Tudo pode ficar para depois.
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import CampoDeData from './CampoDeData';
import { ALTURA, Campo, Grupo } from './partes';
import type { Erros, Opcoes } from './tipos';

const DEPOIS = 'depois';

function Escolha({ id, valor, opcoes, pronta, erro, onMudar }: {
  id: string; valor: string; opcoes: { valor: string; nome: string }[]; pronta: boolean; erro?: string; onMudar: (v: string) => void;
}) {
  return (
    <Select value={valor || DEPOIS} disabled={!pronta} onValueChange={(v) => onMudar(v === DEPOIS ? '' : v)}>
      <SelectTrigger id={id} className={ALTURA} aria-invalid={!!erro}>
        {pronta ? <SelectValue /> : 'Carregando…'}
      </SelectTrigger>
      <SelectContent>
        <SelectItem value={DEPOIS}>Definir depois</SelectItem>
        {opcoes.map((o) => <SelectItem key={o.valor} value={o.valor}>{o.nome}</SelectItem>)}
      </SelectContent>
    </Select>
  );
}

interface Props {
  prazo: string;
  mecanico: string;
  box: string;
  /** undefined enquanto as listas não chegam: o que já estava escolhido continua valendo. */
  opcoes?: Opcoes;
  erros: Erros;
  onMudar: (campo: 'expected_completion' | 'assigned_user_id' | 'box_label', valor: string) => void;
}

export default function QuemEPrazo({ prazo, mecanico, box, opcoes, erros, onMudar }: Props) {
  const cadastrados = opcoes?.boxes ?? [];
  // Box anotado antes e que saiu do cadastro continua na lista, para não sumir da OS ao salvar.
  const boxes = box && !cadastrados.includes(box) ? [...cadastrados, box] : cadastrados;

  return (
    <Grupo titulo="Quem faz e para quando" sub="Pode ficar em branco e ser definido no pátio.">
      <CampoDeData id="expected_completion" rotulo="Prazo combinado" valor={prazo} erro={erros.expected_completion} onMudar={(v) => onMudar('expected_completion', v)} />
      <Campo id="assigned_user_id" rotulo="Mecânico" erro={erros.assigned_user_id}>
        <Escolha
          id="assigned_user_id"
          valor={mecanico}
          pronta={opcoes !== undefined}
          opcoes={(opcoes?.mecanicos ?? []).map((m) => ({ valor: String(m.id), nome: m.nome }))}
          erro={erros.assigned_user_id}
          onMudar={(v) => onMudar('assigned_user_id', v)}
        />
      </Campo>
      <Campo id="box_label" rotulo="Box ou elevador" erro={erros.box_label}>
        {opcoes === undefined || cadastrados.length > 0 ? (
          <Escolha id="box_label" valor={box} pronta={opcoes !== undefined} opcoes={boxes.map((b) => ({ valor: b, nome: b }))} erro={erros.box_label} onMudar={(v) => onMudar('box_label', v)} />
        ) : (
          <>
            <Input id="box_label" maxLength={50} list="boxes-usados" autoComplete="off" className={ALTURA} value={box} placeholder="Definir depois" aria-invalid={!!erros.box_label} onChange={(e) => onMudar('box_label', e.target.value)} />
            <datalist id="boxes-usados">{opcoes.boxes_usados.map((b) => <option key={b} value={b} />)}</datalist>
          </>
        )}
      </Campo>
    </Grupo>
  );
}

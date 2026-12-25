// Gerador de grade cor × tamanho (UC-VLOJ-170), em cima da tabela da grade no Novo produto. Só aparece quando o servidor
// manda `gradeCruzada`, ou seja, com a chave `grade_cruzada` da empresa ligada. A conta mora em grade.ts.
import { useState } from 'react';
import { X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';
import { cruzarGrade, erroDoCruzamento, listaDeNomes } from './grade';
import type { Grade, GradeCruzada, ModeloVariacao } from './grade';

interface Props {
  grade: Grade;
  mudar: (g: Grade) => void;
  opcoes: GradeCruzada;
  modelos: ModeloVariacao[];
  margemPadrao: number;
}

export function GeradorDeGrade({ grade, mudar, opcoes, modelos, margemPadrao }: Props) {
  const [cores, setCores] = useState<string[]>([]);
  const [tamanhos, setTamanhos] = useState<string[]>([]);
  // O que ainda está digitado no campo, sem Enter: também entra na grade.
  const [corDigitada, setCorDigitada] = useState('');
  const [tamanhoDigitado, setTamanhoDigitado] = useState('');
  const [aviso, setAviso] = useState<{ erro: boolean; texto: string } | null>(null);

  const todasCores = listaDeNomes(corDigitada, cores);
  const todosTamanhos = listaDeNomes(tamanhoDigitado, tamanhos);
  const gerar = () => {
    setCores(todasCores);
    setTamanhos(todosTamanhos);
    setCorDigitada('');
    setTamanhoDigitado('');
    const erro = erroDoCruzamento(todasCores, todosTamanhos, grade);
    if (erro) {
      setAviso({ erro: true, texto: erro });
      return;
    }
    const antes = grade.valores.filter((v) => v.nome.trim() !== '').length;
    const modelo = modelos.find((m) => m.nome.trim().toLowerCase() === opcoes.modelo.toLowerCase());
    const nova = cruzarGrade(grade, todasCores, todosTamanhos, margemPadrao, modelo?.id ?? null, opcoes.modelo);
    mudar(nova);
    const n = nova.valores.length - antes;
    setAviso({ erro: false, texto: n === 0 ? 'Todos esses pares já estão na grade.' : `${n} ${n === 1 ? 'variação gerada' : 'variações geradas'}. Confira os preços abaixo.` });
  };
  const pares = todasCores.length * todosTamanhos.length;

  return (
    <Stack gap={3} className="mb-4 rounded-md border border-border p-3" role="group" aria-label="Gerar a grade de cor e tamanho">
      <Grid cols={1} gap={4} className="md:grid-cols-2">
        <Lista rotulo="Cores" dica="Digite e tecle Enter. Pode colar várias separadas por vírgula." exemplo="Ex.: Preto, Azul" valores={cores} mudar={setCores} texto={corDigitada} setTexto={setCorDigitada} sugestoes={opcoes.cores} id="grade_cores" />
        <Stack gap={2}>
          <Lista rotulo="Tamanhos" dica="Escolha uma grade pronta ou digite." exemplo="Ex.: P, M, G" valores={tamanhos} mudar={setTamanhos} texto={tamanhoDigitado} setTexto={setTamanhoDigitado} sugestoes={[]} id="grade_tamanhos" />
          <Inline wrap gap={2} role="group" aria-label="Grades prontas">
            {opcoes.grades.map((g) => (
              <Button key={g.id} type="button" size="sm" variant="outline" className="h-[26px] px-[10px] text-[11.5px]" title={g.tamanhos.join(', ')} onClick={() => setTamanhos(g.tamanhos)}>
                {g.nome}
              </Button>
            ))}
          </Inline>
        </Stack>
      </Grid>
      <Inline wrap gap={3}>
        {/* UC-VLOJ-718: sem tirar o foco do campo. Ao sair dele, os nomes viram etiquetas, o botão desce e o clique se perdia. */}
        <Button type="button" size="sm" onMouseDown={(e) => e.preventDefault()} onClick={gerar}>{pares > 0 ? `Gerar ${pares} ${pares === 1 ? 'variação' : 'variações'}` : 'Gerar variações'}</Button>
        {aviso && <p role={aviso.erro ? 'alert' : 'status'} className={`text-[12px] ${aviso.erro ? 'text-destructive' : 'text-muted-foreground'}`}>{aviso.texto}</p>}
      </Inline>
    </Stack>
  );
}

/** Uma lista de nomes que se digita, se cola ou se escolhe, com o X para tirar cada um. */
function Lista({ id, rotulo, dica, exemplo, valores, mudar, sugestoes, texto, setTexto }: {
  id: string; rotulo: string; dica: string; exemplo: string; valores: string[]; mudar: (v: string[]) => void; sugestoes: string[]; texto: string; setTexto: (t: string) => void;
}) {
  const entrar = (t: string) => {
    mudar(listaDeNomes(t, valores));
    setTexto('');
  };
  return (
    <div>
      <Label htmlFor={id}>{rotulo}</Label>
      <Input
        id={id}
        list={sugestoes.length > 0 ? `${id}_usadas` : undefined}
        autoComplete="off"
        value={texto}
        placeholder={exemplo}
        onChange={(e) => (e.target.value.endsWith(',') ? entrar(e.target.value) : setTexto(e.target.value))}
        onKeyDown={(e) => {
          if (e.key !== 'Enter') return;
          e.preventDefault(); // Enter aqui não salva o produto
          entrar(texto);
        }}
        onBlur={() => entrar(texto)}
      />
      {sugestoes.length > 0 && <datalist id={`${id}_usadas`}>{sugestoes.map((s) => <option key={s} value={s} />)}</datalist>}
      <p className="pb-help mt-1">{dica}</p>
      {valores.length > 0 && (
        <Inline wrap gap={1} className="mt-2" role="list" aria-label={`${rotulo} escolhidos`}>
          {valores.map((v) => (
            <Inline key={v} gap={1} role="listitem" className="rounded-md border border-border bg-muted px-2 py-0.5 text-[12px]">
              {v}
              <button type="button" aria-label={`Tirar ${v}`} onClick={() => mudar(valores.filter((x) => x !== v))}><X className="size-3" /></button>
            </Inline>
          ))}
        </Inline>
      )}
    </div>
  );
}

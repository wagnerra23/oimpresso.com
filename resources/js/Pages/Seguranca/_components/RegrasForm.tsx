import { useState, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { Inline } from '@/Components/layout';
import { enviar, type Funcao, type Horario, type Regras, type Resposta } from './tipos';

const DIAS = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
const COMERCIAL: Horario = { dias: [1, 2, 3, 4, 5], de: '07:00', ate: '19:00' };

function Bloco({ titulo, ajuda, children }: { titulo: string; ajuda: string; children: ReactNode }) {
  return (
    <fieldset className="space-y-3 border-b border-border pb-5 last:border-0 last:pb-0">
      <legend className="text-sm font-semibold text-foreground">{titulo}</legend>
      <p className="text-xs text-muted-foreground">{ajuda}</p>
      {children}
    </fieldset>
  );
}

export function RegrasForm({ regras, funcoes, meuIp }: { regras: Regras; funcoes: Funcao[]; meuIp: string }) {
  const [r, setR] = useState(regras);
  const [redes, setRedes] = useState(regras.redes.join('\n'));
  const [ocupado, setOcupado] = useState(false);
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [fora, setFora] = useState<{ pessoa: string; vezes: number }[] | null>(null);
  const muda = (parte: Partial<Regras>) => { setR((a) => ({ ...a, ...parte })); setFora(null); };
  const listaDeRedes = () => redes.split(/[\s,;]+/).filter(Boolean);
  const marca = (lista: number[], id: number, on: boolean) => (on ? [...lista, id].sort((a, b) => a - b) : lista.filter((x) => x !== id));

  const conferir = async () => {
    setOcupado(true);
    const x = await enviar<Resposta & { pessoas?: { pessoa: string; vezes: number }[] }>('/seguranca/previa', 'POST', { horario: r.horario, redes: listaDeRedes() });
    setOcupado(false);
    if (x.pessoas) setFora(x.pessoas); else setAviso({ ok: false, texto: x.msg ?? 'Não foi possível conferir.' });
  };
  const salvar = async (e: FormEvent) => {
    e.preventDefault();
    setOcupado(true);
    const x = await enviar<Resposta>('/seguranca/regras', 'PUT', { ...r, redes: listaDeRedes() });
    setOcupado(false);
    setAviso({ ok: !!x.success, texto: x.msg ?? '' });
  };

  return (
    <form onSubmit={salvar} className="space-y-5" data-contract="regras">
      <Bloco titulo="Segundo fator" ajuda="Além da senha, a pessoa digita um código do celular. Quem ainda não configurou faz isso na próxima entrada.">
        <RadioGroup value={r.segundo_fator} onValueChange={(v) => muda({ segundo_fator: v as Regras['segundo_fator'] })} className="gap-2">
          {([['livre', 'Cada pessoa decide'], ['todos', 'Obrigatório para todos'], ['funcoes', 'Obrigatório para algumas funções']] as const).map(([v, t]) => (
            <Inline gap={2} key={v}><RadioGroupItem value={v} id={`sf-${v}`} /><Label htmlFor={`sf-${v}`} className="font-normal">{t}</Label></Inline>
          ))}
        </RadioGroup>
        {r.segundo_fator === 'funcoes' ? (
          <Inline wrap align="stretch" className="gap-x-5 gap-y-2 pl-6">
            {funcoes.map((f) => (
              <Inline gap={2} key={f.id}>
                <Checkbox id={`fn-${f.id}`} checked={r.segundo_fator_funcoes.includes(f.id)} onCheckedChange={(c) => muda({ segundo_fator_funcoes: marca(r.segundo_fator_funcoes, f.id, c === true) })} />
                <Label htmlFor={`fn-${f.id}`} className="font-normal">{f.nome}</Label>
              </Inline>
            ))}
          </Inline>
        ) : null}
      </Bloco>

      <Bloco titulo="Dia e horário" ajuda="Fora do horário a equipe não entra, e quem está dentro sai. Não vale para administrador.">
        <Inline gap={2}>
          <Switch id="horario" checked={r.horario !== null} onCheckedChange={(on) => muda({ horario: on ? COMERCIAL : null })} />
          <Label htmlFor="horario" className="font-normal">Limitar por horário</Label>
        </Inline>
        {r.horario ? (
          <div className="space-y-3 pl-1">
            <Inline wrap align="stretch" className="gap-x-4 gap-y-2">
              {DIAS.map((d, i) => (
                <Inline className="gap-1.5" key={d}>
                  <Checkbox id={`dia-${i}`} checked={r.horario!.dias.includes(i + 1)} onCheckedChange={(c) => muda({ horario: { ...r.horario!, dias: marca(r.horario!.dias, i + 1, c === true) } })} />
                  <Label htmlFor={`dia-${i}`} className="font-normal">{d}</Label>
                </Inline>
              ))}
            </Inline>
            <Inline wrap align="end" gap={3}>
              {(['de', 'ate'] as const).map((k) => (
                <div key={k} className="space-y-1"><Label htmlFor={`h-${k}`}>{k === 'de' ? 'Das' : 'Às'}</Label>
                  <Input id={`h-${k}`} type="time" className="w-32" value={r.horario![k]} onChange={(e) => muda({ horario: { ...r.horario!, [k]: e.target.value } })} /></div>
              ))}
            </Inline>
          </div>
        ) : null}
      </Bloco>

      <Bloco titulo="Rede" ajuda={`Só entra quem estiver nestes endereços, um por linha. Vazio libera de qualquer lugar. Você está em ${meuIp}. Não vale para administrador.`}>
        <Textarea aria-label="Endereços de rede liberados" rows={3} className="max-w-md font-mono text-sm" value={redes} placeholder="203.0.113.10" onChange={(e) => { setRedes(e.target.value); setFora(null); }} />
      </Bloco>

      {r.horario || redes.trim() ? (
        <div className="space-y-2 rounded-md bg-muted/50 p-3 text-sm">
          <Button type="button" size="sm" variant="outline" onClick={conferir} disabled={ocupado}>Conferir quem ficaria de fora</Button>
          {fora ? (fora.length === 0
            ? <p role="status">Ninguém que entrou nos últimos 30 dias ficaria de fora.</p>
            : <ul role="status" className="space-y-1">{fora.map((p) => <li key={p.pessoa}><b>{p.pessoa}</b>: {p.vezes} {p.vezes === 1 ? 'entrada' : 'entradas'} nos últimos 30 dias</li>)}</ul>) : null}
        </div>
      ) : null}

      <Bloco titulo="Senha" ajuda="Vale para senha nova. Zero desliga a regra.">
        <Inline wrap gap={4} align="stretch">
          {([['senha_minimo', 'Tamanho mínimo', 8, 64], ['senha_validade_dias', 'Vence em (dias)', 0, 730], ['senha_sem_repetir', 'Não repetir as últimas', 0, 12]] as const).map(([k, t, min, max]) => (
            <div key={k} className="space-y-1"><Label htmlFor={k}>{t}</Label>
              <Input id={k} type="number" min={min} max={max} className="w-36" value={r[k]} onChange={(e) => muda({ [k]: Number(e.target.value) } as Partial<Regras>)} /></div>
          ))}
        </Inline>
      </Bloco>

      <Bloco titulo="Conta sem uso" ajuda="Quem passa deste tempo sem entrar é barrado na próxima entrada, até você liberar em Pessoas. De 15 a 180 dias; zero desliga. Não vale para administrador.">
        <Input type="number" min={0} max={180} className="w-36" aria-label="Bloquear conta sem uso há quantos dias" value={r.sem_uso_dias} onChange={(e) => muda({ sem_uso_dias: Number(e.target.value) })} />
      </Bloco>

      <Inline gap={3}>
        <Button type="submit" disabled={ocupado}>Salvar regras</Button>
        {aviso ? <p role="status" className={aviso.ok ? 'text-sm text-muted-foreground' : 'text-sm text-destructive'}>{aviso.texto}</p> : null}
      </Inline>
    </form>
  );
}

import { useState, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { Inline } from '@/Components/layout';
import { enviar, type Funcao, type Horario, type QuemMudaria, type Regras, type Resposta } from './tipos';

const DIAS = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
const CONFERENCIAS = [
  ['conferir_leituras', 'Valores só para quem tem a permissão', 'Totais, lucro, contas, despesas e documento dos colegas, na tela e na API.'],
  ['conferir_loja', 'Cada um só na sua loja', 'Venda, compra, nota, despesa e estoque de outra loja não aparecem, não abrem nem gravam, nem pelo endereço direto. O fechamento fiscal, que é da empresa inteira, fica com quem tem todas as lojas. Empresa de uma loja só não limita ninguém. Loja desativada que já teve movimento conta, e fica para quem a tem marcada.'],
  ['conferir_jana', 'Jana responde só o que a pessoa vê', 'Faturamento, recebimentos, metas e consultas seguem a permissão das telas de quem pergunta.'],
  ['relatorios_so_as_proprias', 'Só as próprias vendas também nos relatórios', 'Quem na lista de Vendas só vê as próprias passa a ver só as próprias, e as da equipe, em Vendas por produto, Pagamentos de venda e Comissão por vendedor.'],
  ['conferir_funcao_de_terceiros', 'Ninguém dá mais acesso do que tem', 'Quem cadastra usuário ou função só passa adiante o que também pode.'],
  ['separar_tarefas', 'Não juntar tarefas que convém separar', 'Função nova ou alterada que passe a cadastrar fornecedor e pagar, vender e apagar a venda, e os outros pares, é recusada.'],
  ['encerrar_outros_ao_trocar_senha', 'Trocar a senha encerra os outros aparelhos', 'A pessoa continua só onde trocou.'],
  ['avisar_lugar_novo', 'Avisar por e-mail entrada de aparelho ou lugar novo', 'O aviso vai para a dona da conta, com o aparelho, a hora e a rede.'],
  ['pedir_senha_de_novo', 'Pedir a senha de novo nas telas sensíveis', 'Usuários, funções, segurança, configurações, credenciais, contas de cobrança e cópias. Vale por 15 minutos.'],
  ['auditar_leitura', 'Registrar quem abriu cadastro', 'Cliente, usuário e folha. Aparece na aba Cadastros.'],
  ['contar_uso', 'Contar o uso por área', 'Em que dia cada pessoa usou cada área. Serve para sugerir, em Revisão, o que tirar de cada função.'],
  ['proprio_limite', 'Limite de desconto e comissão com o administrador', 'Quem edita usuários não aumenta o próprio limite nem a própria comissão.'],
  ['senha_em_todo_cadastro', 'Senha difícil também para pessoa de contato', 'O cliente que entra no portal segue a mesma regra de senha nova.'],
  ['menu_segue_permissao', 'Menu só com o que a pessoa abre', 'RH e mensagens deixam de mostrar telas que recusariam a entrada.'],
  ['varias_empresas', 'Trocar de empresa sem sair', 'Quem tem login aqui e em outra empresa liga os dois em Meu perfil, com a senha de cada um. As duas precisam liberar.'],
] as const;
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

export function RegrasForm({ regras, funcoes, meuIp, campos = {} }: { regras: Regras; funcoes: Funcao[]; meuIp: string; campos?: Record<string, string> }) {
  const [r, setR] = useState(regras);
  const [redes, setRedes] = useState(regras.redes.join('\n'));
  const [ocupado, setOcupado] = useState(false);
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [fora, setFora] = useState<{ pessoa: string; vezes: number }[] | null>(null);
  const [mudaria, setMudaria] = useState<QuemMudaria | null>(null);
  const muda = (parte: Partial<Regras>) => { setR((a) => ({ ...a, ...parte })); setFora(null); };
  const listaDeRedes = () => redes.split(/[\s,;]+/).filter(Boolean);
  const marca = (lista: number[], id: number, on: boolean) => (on ? [...lista, id].sort((a, b) => a - b) : lista.filter((x) => x !== id));

  const semVer = (campo: string) => (r.campos_escondidos as Record<string, number[]>)[campo] ?? [];

  const conferir = async () => {
    setOcupado(true);
    const x = await enviar<Resposta & { pessoas?: { pessoa: string; vezes: number }[] }>('/seguranca/previa', 'POST', { horario: r.horario, redes: listaDeRedes() });
    setOcupado(false);
    if (x.pessoas) setFora(x.pessoas); else setAviso({ ok: false, texto: x.msg ?? 'Não foi possível conferir.' });
  };
  const verQuemMudaria = async () => {
    setOcupado(true);
    const x = await enviar<Resposta & { regras?: QuemMudaria }>('/seguranca/quem-mudaria', 'GET');
    setOcupado(false);
    if (x.regras) setMudaria(x.regras); else setAviso({ ok: false, texto: x.msg ?? 'Não foi possível conferir.' });
  };
  const salvar = async (e: FormEvent) => {
    e.preventDefault();
    setOcupado(true);
    // Suporte e cópia dos dados têm a própria aba.
    const { suporte_pede_sim: _s, suporte_liberado_ate: _l, copia_dos_dados: _c, ...minhas } = r;
    const x = await enviar<Resposta>('/seguranca/regras', 'PUT', { ...minhas, redes: listaDeRedes() });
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

      {Object.keys(campos).length > 0 && funcoes.length > 0 ? (
        <Bloco titulo="Campos escondidos" ajuda="Marque a função que não deve ver o campo. Some das telas, das planilhas e da API, e quem não vê também não troca. Nota e recibo seguem completos. Administrador vê tudo, e quem tem duas funções vê o que uma delas vê.">
          {Object.entries(campos).map(([campo, nome]) => (
            <div key={campo} role="group" aria-label={nome} className="space-y-1">
              <p className="text-sm">{nome}</p>
              <Inline wrap align="stretch" className="gap-x-5 gap-y-2 pl-6">
                {funcoes.filter((f) => f.nome !== 'Admin').map((f) => (
                  <Inline gap={2} key={f.id}>
                    <Checkbox id={`ce-${campo}-${f.id}`} checked={semVer(campo).includes(f.id)} onCheckedChange={(c) => muda({ campos_escondidos: { ...r.campos_escondidos, [campo]: marca(semVer(campo), f.id, c === true) } })} />
                    <Label htmlFor={`ce-${campo}-${f.id}`} className="font-normal">{f.nome}</Label>
                  </Inline>
                ))}
              </Inline>
            </div>
          ))}
        </Bloco>
      ) : null}

      <Bloco titulo="Conferências" ajuda="Podem tirar de alguém o que hoje aparece. Confira quem mudaria antes de ligar.">
        {CONFERENCIAS.map(([k, t, ajuda]) => (
          <Inline gap={2} align="start" key={k}>
            <Switch id={k} checked={r[k]} onCheckedChange={(on) => muda({ [k]: on } as Partial<Regras>)} aria-describedby={`${k}-ajuda`} />
            <div><Label htmlFor={k} className="font-normal">{t}</Label><p id={`${k}-ajuda`} className="text-xs text-muted-foreground">{ajuda}</p></div>
          </Inline>
        ))}
        <Button type="button" size="sm" variant="outline" onClick={verQuemMudaria} disabled={ocupado}>Conferir quem mudaria</Button>
        {mudaria ? (
          <div role="status" className="space-y-2 rounded-md bg-muted/50 p-3 text-sm">
            {CONFERENCIAS.slice(0, 4).map(([k, t]) => (
              <div key={k}>
                <p className="font-medium">{t}</p>
                {mudaria[k as keyof QuemMudaria].length === 0 ? <p>Ninguém mudaria.</p>
                  : <ul className="space-y-1">{mudaria[k as keyof QuemMudaria].map((p, i) => <li key={i}><b>{p.pessoa}</b> {p.muda}</li>)}</ul>}
              </div>
            ))}
          </div>
        ) : null}
      </Bloco>

      <Inline gap={3}>
        <Button type="submit" disabled={ocupado}>Salvar regras</Button>
        {aviso ? <p role="status" className={aviso.ok ? 'text-sm text-muted-foreground' : 'text-sm text-destructive'}>{aviso.texto}</p> : null}
      </Inline>
    </form>
  );
}

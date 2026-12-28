// @memcofre
//   tela: /clinica/equipe
//   module: Clinica
//   stories: US-CLIN-004 (UC-CLINEQ-01..05) · PR C4 (C4-09, C4-10)
//   permissao: clinica.equipe (só o Responsável técnico)
//
// Equipe da clínica: quem está, com que nível, e a entrada de mais uma pessoa já com o nível: nova, ou
// alguém que já entra no sistema por esta empresa (aí o login, a senha e os acessos não mudam). O
// supervisionado escolhe o supervisor; a Recepção não tem profissão (nunca dado clínico).
import AppShellV2 from '@/Layouts/AppShellV2';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ShieldCheck, UserPlus } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { chamar, mensagemDeErro } from './_components/api';
import { Escolha } from './_components/Escolha';
import { UFS } from './_components/ufs';

interface Opcao { chave: string; rotulo: string }
interface Membro { id: number; nome: string; nivel: string | null; profissao: string | null; supervisor_user_id: number | null }
interface Props { membros: Membro[]; niveis: Opcao[]; profissoes: Opcao[]; pessoas: Opcao[]; seguranca?: string | null }

const NOVA = 'nova';
const VAZIO = { user_id: '', nome: '', email: '', usuario: '', senha: '', nivel: 'profissional', profissao: '', numero: '', uf_conselho: '', supervisor_user_id: '' };
const ROTULOS = { nome: 'Nome', email: 'E-mail', usuario: 'Usuário', senha: 'Senha inicial' } as const;

export default function ClinicaEquipe({ membros: iniciais, niveis, profissoes, pessoas: disponiveis, seguranca }: Props) {
  const [membros, setMembros] = useState(iniciais);
  const [pessoas, setPessoas] = useState(disponiveis);
  const [f, setF] = useState({ ...VAZIO, profissao: profissoes[0]?.chave ?? '' });
  const [msg, setMsg] = useState<string | null>(null);
  const rotulo = (lista: Opcao[], k: string | null) => lista.find((o) => o.chave === k)?.rotulo ?? '—';
  const set = (k: keyof typeof VAZIO, v: string) => setF((o) => ({ ...o, [k]: v }));

  const convidar = async (e: FormEvent) => {
    e.preventDefault();
    const { user_id, nome, email, usuario, senha, ...resto } = f;
    const quem = user_id ? { user_id: Number(user_id) } : { nome, email, usuario, senha };
    const r = await chamar<{ membros: Membro[]; pessoas: Opcao[] }>('POST', '/clinica/equipe', { ...resto, ...quem, supervisor_user_id: f.supervisor_user_id ? Number(f.supervisor_user_id) : null, profissao: f.nivel === 'recepcao' ? null : f.profissao });
    if (!r.ok) return setMsg(mensagemDeErro(r.json));
    setMembros(r.json.membros);
    setPessoas(r.json.pessoas);
    setF({ ...VAZIO, profissao: profissoes[0]?.chave ?? '' });
    setMsg(user_id ? 'Pessoa adicionada. Ela entra com o usuário e a senha que já usa.' : 'Pessoa adicionada. Passe a ela o usuário e a senha.');
  };
  const mudarNivel = async (id: number, nivel: string) => {
    const r = await chamar<{ membros: Membro[] }>('PATCH', `/clinica/equipe/${id}/nivel`, { nivel });
    if (!r.ok) return setMsg(mensagemDeErro(r.json));
    setMembros(r.json.membros);
  };

  return (
    <div data-screen-label="Clínica · Equipe">
      <PageHeader title="Equipe" subtitle="Quem atende, quem recebe e o que cada um vê"
        actions={seguranca ? <Button variant="outline" asChild className="min-h-11"><Link href={seguranca}><ShieldCheck className="size-4" aria-hidden="true" /> Segurança</Link></Button> : undefined} />
      <Stack gap={4} className="mx-auto w-full max-w-2xl p-4 text-base" data-u2-corpo="">
        {msg && <p role="status" className="rounded-lg border border-border bg-muted p-3 text-base">{msg}</p>}
        <ul className="flex flex-col divide-y divide-border rounded-lg border border-border" data-contract="membros">
          {membros.map((m) => (
            <li key={m.id} className="flex min-h-12 flex-wrap items-center justify-between gap-2 px-4 py-2">
              <span className="text-base">{m.nome}<span className="block text-base text-muted-foreground">{rotulo(profissoes, m.profissao)}</span></span>
              <Escolha id={`nivel-${m.id}`} rotulo={`Nível de ${m.nome}`} className="max-w-56" valor={m.nivel ?? ''} opcoes={niveis} aoMudar={(v) => void mudarNivel(m.id, v)} />
            </li>
          ))}
        </ul>
        <form onSubmit={convidar} className="flex flex-col gap-3 rounded-lg border border-border p-4" data-contract="convidar">
          <h2 className="text-base font-semibold">Adicionar pessoa</h2>
          {pessoas.length > 0 && (
            <div>
              <Label variant="shadcn" className="text-base" htmlFor="eq-quem">Quem</Label>
              <Escolha id="eq-quem" valor={f.user_id || NOVA} opcoes={[{ chave: NOVA, rotulo: 'Pessoa nova' }, ...pessoas]} aoMudar={(v) => set('user_id', v === NOVA ? '' : v)} />
              {f.user_id && <p className="mt-1 text-base text-muted-foreground">Já entra no sistema por esta empresa. O usuário, a senha e os acessos que tem continuam iguais.</p>}
            </div>
          )}
          {!f.user_id && (['nome', 'email', 'usuario', 'senha'] as const).map((k) => (
            <div key={k}>
              <Label variant="shadcn" className="text-base" htmlFor={`eq-${k}`}>{ROTULOS[k]}</Label>
              <Input variant="shadcn" id={`eq-${k}`} type={k === 'senha' ? 'password' : k === 'email' ? 'email' : 'text'} className="h-11 min-h-11 text-base md:text-base" value={f[k]} onChange={(e) => set(k, e.target.value)} />
            </div>
          ))}
          <div>
            <Label variant="shadcn" className="text-base" htmlFor="eq-nivel">Nível</Label>
            <Escolha id="eq-nivel" valor={f.nivel} opcoes={niveis} aoMudar={(v) => set('nivel', v)} />
          </div>
          {f.nivel !== 'recepcao' && (
            <>
              <div>
                <Label variant="shadcn" className="text-base" htmlFor="eq-prof">Profissão</Label>
                <Escolha id="eq-prof" valor={f.profissao} opcoes={profissoes} aoMudar={(v) => set('profissao', v)} />
              </div>
              <div>
                <Label variant="shadcn" className="text-base" htmlFor="eq-num">Número no conselho</Label>
                <Input variant="shadcn" id="eq-num" className="h-11 min-h-11 text-base md:text-base" value={f.numero} onChange={(e) => set('numero', e.target.value)} />
              </div>
              <div>
                <Label variant="shadcn" className="text-base" htmlFor="eq-ufc">Estado do conselho</Label>
                <Escolha id="eq-ufc" valor={f.uf_conselho} vazio="Escolha o estado" opcoes={UFS} aoMudar={(v) => set('uf_conselho', v)} />
              </div>
            </>
          )}
          {f.nivel === 'supervisionado' && (
            <div>
              <Label variant="shadcn" className="text-base" htmlFor="eq-sup">Supervisor</Label>
              <Escolha id="eq-sup" valor={f.supervisor_user_id} vazio="Escolha o supervisor" aoMudar={(v) => set('supervisor_user_id', v)}
                opcoes={membros.filter((m) => m.nivel === 'profissional' || m.nivel === 'responsavel_tecnico').map((m) => ({ chave: String(m.id), rotulo: m.nome }))} />
            </div>
          )}
          <Button type="submit" className="min-h-11 text-base"><UserPlus className="size-4" aria-hidden="true" /> Adicionar</Button>
        </form>
      </Stack>
    </div>
  );
}

ClinicaEquipe.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
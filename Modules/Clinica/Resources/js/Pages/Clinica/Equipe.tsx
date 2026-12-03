// @memcofre
//   tela: /clinica/equipe
//   module: Clinica
//   stories: US-CLIN-004 (UC-CLINEQ-01..03) · PR C4 (C4-09, C4-10)
//   permissao: clinica.equipe (só o Responsável técnico)
//
// Equipe da clínica: quem está, com que nível, e o convite de uma pessoa nova já com o nível. O
// supervisionado escolhe o supervisor; a Recepção não tem profissão (nunca dado clínico).
import AppShellV2 from '@/Layouts/AppShellV2';
import { useState, type FormEvent, type ReactNode } from 'react';
import { UserPlus } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { chamar, mensagemDeErro } from './_components/api';

interface Opcao { chave: string; rotulo: string }
interface Membro { id: number; nome: string; nivel: string | null; profissao: string | null; supervisor_user_id: number | null }
interface Props { membros: Membro[]; niveis: Opcao[]; profissoes: Opcao[] }

const VAZIO = { nome: '', email: '', usuario: '', senha: '', nivel: 'profissional', profissao: '', numero: '', uf_conselho: 'SC', supervisor_user_id: '' };
const SELECT = 'flex min-h-11 w-full rounded-md border border-input bg-background px-3 text-base';
const ROTULOS = { nome: 'Nome', email: 'E-mail', usuario: 'Usuário', senha: 'Senha inicial' } as const;

export default function ClinicaEquipe({ membros: iniciais, niveis, profissoes }: Props) {
  const [membros, setMembros] = useState(iniciais);
  const [f, setF] = useState({ ...VAZIO, profissao: profissoes[0]?.chave ?? '' });
  const [msg, setMsg] = useState<string | null>(null);
  const rotulo = (lista: Opcao[], k: string | null) => lista.find((o) => o.chave === k)?.rotulo ?? '—';
  const set = (k: keyof typeof VAZIO, v: string) => setF((o) => ({ ...o, [k]: v }));

  const convidar = async (e: FormEvent) => {
    e.preventDefault();
    const r = await chamar<{ membros: Membro[] }>('POST', '/clinica/equipe', { ...f, supervisor_user_id: f.supervisor_user_id ? Number(f.supervisor_user_id) : null, profissao: f.nivel === 'recepcao' ? null : f.profissao });
    if (!r.ok) return setMsg(mensagemDeErro(r.json));
    setMembros(r.json.membros);
    setF({ ...VAZIO, profissao: profissoes[0]?.chave ?? '' });
    setMsg('Pessoa adicionada. Passe a ela o usuário e a senha.');
  };
  const mudarNivel = async (id: number, nivel: string) => {
    const r = await chamar<{ membros: Membro[] }>('PATCH', `/clinica/equipe/${id}/nivel`, { nivel });
    if (!r.ok) return setMsg(mensagemDeErro(r.json));
    setMembros(r.json.membros);
  };

  return (
    <div data-screen-label="Clínica · Equipe">
      <PageHeader title="Equipe" subtitle="Quem atende, quem recebe e o que cada um vê" />
      <Stack gap={4} className="mx-auto w-full max-w-2xl p-4">
        {msg && <p role="status" className="rounded-lg border border-border bg-muted p-3 text-sm">{msg}</p>}
        <ul className="flex flex-col divide-y divide-border rounded-xl border border-border" data-contract="membros">
          {membros.map((m) => (
            <li key={m.id} className="flex min-h-12 flex-wrap items-center justify-between gap-2 px-4 py-2">
              <span className="text-base">{m.nome}<span className="block text-xs text-muted-foreground">{rotulo(profissoes, m.profissao)}</span></span>
              <select aria-label={`Nível de ${m.nome}`} className={`${SELECT} max-w-56`} value={m.nivel ?? ''} onChange={(e) => mudarNivel(m.id, e.target.value)}>
                {niveis.map((n) => <option key={n.chave} value={n.chave}>{n.rotulo}</option>)}
              </select>
            </li>
          ))}
        </ul>
        <form onSubmit={convidar} className="flex flex-col gap-3 rounded-xl border border-border p-4" data-contract="convidar">
          <h2 className="text-base font-semibold">Adicionar pessoa</h2>
          {(['nome', 'email', 'usuario', 'senha'] as const).map((k) => (
            <div key={k}>
              <Label htmlFor={`eq-${k}`}>{ROTULOS[k]}</Label>
              <Input id={`eq-${k}`} type={k === 'senha' ? 'password' : k === 'email' ? 'email' : 'text'} className="min-h-11 text-base" value={f[k]} onChange={(e) => set(k, e.target.value)} />
            </div>
          ))}
          <div>
            <Label htmlFor="eq-nivel">Nível</Label>
            <select id="eq-nivel" className={SELECT} value={f.nivel} onChange={(e) => set('nivel', e.target.value)}>
              {niveis.map((n) => <option key={n.chave} value={n.chave}>{n.rotulo}</option>)}
            </select>
          </div>
          {f.nivel !== 'recepcao' && (
            <>
              <div>
                <Label htmlFor="eq-prof">Profissão</Label>
                <select id="eq-prof" className={SELECT} value={f.profissao} onChange={(e) => set('profissao', e.target.value)}>
                  {profissoes.map((p) => <option key={p.chave} value={p.chave}>{p.rotulo}</option>)}
                </select>
              </div>
              <div>
                <Label htmlFor="eq-num">Número no conselho</Label>
                <Input id="eq-num" className="min-h-11 text-base" value={f.numero} onChange={(e) => set('numero', e.target.value)} />
              </div>
            </>
          )}
          {f.nivel === 'supervisionado' && (
            <div>
              <Label htmlFor="eq-sup">Supervisor</Label>
              <select id="eq-sup" className={SELECT} value={f.supervisor_user_id} onChange={(e) => set('supervisor_user_id', e.target.value)}>
                <option value="">Escolha</option>
                {membros.filter((m) => m.nivel === 'profissional' || m.nivel === 'responsavel_tecnico').map((m) => <option key={m.id} value={m.id}>{m.nome}</option>)}
              </select>
            </div>
          )}
          <Button type="submit" className="min-h-11"><UserPlus className="size-4" aria-hidden="true" /> Adicionar</Button>
        </form>
      </Stack>
    </div>
  );
}

ClinicaEquipe.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
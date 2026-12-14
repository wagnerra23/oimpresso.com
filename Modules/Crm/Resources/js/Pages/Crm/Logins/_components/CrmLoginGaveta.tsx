// Gaveta "Editar login" (onda F-backend, UC-CRMLOG-07/08). Lê de GET /crm/contact-login/{id}/dados e
// grava por PATCH na mesma rota. A senha nunca vem do servidor: o campo nasce vazio e só troca se
// for preenchido (com confirmação). Comissão não está aqui — percentual de comissão é valor e segue
// no modal da tela clássica.

import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline, Stack } from '@/Components/layout';
import { CrmGaveta, CrmPilula, CrmSecao } from '../../_components/CrmBlocos';
import { crmJson } from '../../_components/crmJson';

interface Dados {
  surname: string | null; first_name: string; last_name: string | null; email: string | null;
  username: string; contact_no: string | null; crm_department: string | null; crm_designation: string | null;
  ativo: boolean;
}

type Campo = keyof Omit<Dados, 'ativo'>;

const CAMPOS: { campo: Campo; rotulo: string; tipo?: string }[] = [
  { campo: 'surname', rotulo: 'Tratamento' },
  { campo: 'first_name', rotulo: 'Nome' },
  { campo: 'last_name', rotulo: 'Sobrenome' },
  { campo: 'username', rotulo: 'Nome de usuário' },
  { campo: 'email', rotulo: 'E-mail', tipo: 'email' },
  { campo: 'contact_no', rotulo: 'Telefone' },
  { campo: 'crm_department', rotulo: 'Departamento' },
  { campo: 'crm_designation', rotulo: 'Designação' },
];

export default function CrmLoginGaveta({ id, nome, onFechar, onSalvo }: {
  id: number; nome: string; onFechar: () => void; onSalvo: (msg: string) => void;
}) {
  const [dados, setDados] = useState<Dados | null>(null);
  const [falhou, setFalhou] = useState<string | null>(null);
  const [senha, setSenha] = useState('');
  const [confirma, setConfirma] = useState('');
  const [erros, setErros] = useState<Record<string, string>>({});
  const [salvando, setSalvando] = useState(false);

  useEffect(() => {
    let vivo = true;
    crmJson<Dados>(`/crm/contact-login/${id}/dados`).then((r) => {
      if (!vivo) return;
      if (r.ok && r.dados) setDados(r.dados);
      else setFalhou(r.status === 404 ? 'Este login não existe mais ou não é do seu negócio.' : (r.msg ?? 'Não foi possível abrir o login.'));
    });
    return () => { vivo = false; };
  }, [id]);

  const muda = (campo: Campo, valor: string) => setDados((d) => (d ? { ...d, [campo]: valor } : d));

  async function salvar() {
    if (!dados) return;
    if (senha && senha !== confirma) { setErros({ password: 'A confirmação não bate com a senha.' }); return; }
    setSalvando(true);
    const r = await crmJson(`/crm/contact-login/${id}/dados`, 'PATCH', {
      ...dados, password: senha || null, password_confirmation: confirma || null,
    });
    setSalvando(false);
    if (r.ok) { onSalvo(r.msg ?? 'Login atualizado.'); return; }
    setErros(Object.keys(r.erros).length ? r.erros : { geral: r.msg ?? 'Não foi possível salvar. Tente de novo.' });
  }

  const erroDe = (campo: string) => erros[campo]
    ? <p id={`login-${campo}-erro`} role="alert" className="text-xs text-destructive">{erros[campo]}</p>
    : null;

  return (
    <CrmGaveta
      data-contract="crm-login-gaveta"
      selo={<CrmPilula tom={dados?.ativo === false ? 'mute' : 'ok'}>{dados?.ativo === false ? 'Inativo' : 'Ativo'}</CrmPilula>}
      titulo={`Editar login de ${nome || 'contato'}`}
      subtitulo="A senha só muda se você digitar uma nova."
      onFechar={onFechar}
      rodape={dados ? (
        <>
          <Button variant="outline" onClick={onFechar}>Cancelar</Button>
          <Button onClick={salvar} disabled={salvando}>{salvando ? 'Salvando…' : 'Salvar login'}</Button>
        </>
      ) : null}
    >
      {falhou ? <p role="alert" className="px-[18px] text-sm text-destructive">{falhou}</p> : null}
      {!dados && !falhou ? <Stack gap={2} className="px-[18px]"><Skeleton className="h-8 w-full" /><Skeleton className="h-8 w-full" /><Skeleton className="h-8 w-full" /></Stack> : null}
      {dados ? (
        <>
          <CrmSecao titulo="Dados do login">
            <Stack gap={3}>
              {CAMPOS.map(({ campo, rotulo, tipo }) => (
                <Stack key={campo} gap={1}>
                  <Label htmlFor={`login-${campo}`}>{rotulo}</Label>
                  <Input id={`login-${campo}`} type={tipo ?? 'text'} value={dados[campo] ?? ''}
                    aria-invalid={!!erros[campo]} aria-describedby={erros[campo] ? `login-${campo}-erro` : undefined}
                    onChange={(e) => muda(campo, e.target.value)} />
                  {erroDe(campo)}
                </Stack>
              ))}
              <Inline gap={2} align="center">
                <Switch id="login-ativo" checked={dados.ativo} onCheckedChange={(v) => setDados((d) => (d ? { ...d, ativo: v } : d))} />
                <Label htmlFor="login-ativo">Login ativo</Label>
              </Inline>
            </Stack>
          </CrmSecao>
          <CrmSecao titulo="Trocar senha">
            <Stack gap={3}>
              <Stack gap={1}>
                <Label htmlFor="login-password">Nova senha</Label>
                <Input id="login-password" type="password" autoComplete="new-password" value={senha}
                  aria-invalid={!!erros.password} aria-describedby={erros.password ? 'login-password-erro' : undefined}
                  onChange={(e) => setSenha(e.target.value)} />
                {erroDe('password')}
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="login-confirma">Confirmar nova senha</Label>
                <Input id="login-confirma" type="password" autoComplete="new-password" value={confirma} onChange={(e) => setConfirma(e.target.value)} />
              </Stack>
            </Stack>
          </CrmSecao>
          {erros.geral ? <p role="alert" className="px-[18px] pb-3 text-sm text-destructive">{erros.geral}</p> : null}
        </>
      ) : null}
    </CrmGaveta>
  );
}

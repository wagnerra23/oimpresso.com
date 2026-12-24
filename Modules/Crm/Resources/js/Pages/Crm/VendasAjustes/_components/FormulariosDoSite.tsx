// Formulário para colar no site da empresa: quem preenche vira contato e negócio no funil (US-CRM-096 e US-CRM-103).

import { useState } from 'react';
import { Copy, Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import { CRM_BOTAO, CrmCartao, CrmGaveta, CrmPilula } from '../../_components/CrmBlocos';
import { Campo, Escolha } from '../../_components/vendas';
import { copiar, useEnviar, type Opcao } from '../../_components/vendasUtil';
import type { Formulario } from './tipos';

/** O campo `website` é a armadilha: gente não vê, robô preenche e o envio é descartado. */
export const htmlDoFormulario = (endereco: string) => `<form action="${endereco}" method="post">
  <label>Nome <input name="nome" required minlength="2" maxlength="120"></label>
  <label>Telefone <input name="telefone" type="tel" required maxlength="30"></label>
  <label>E-mail <input name="email" type="email" maxlength="191"></label>
  <label>Mensagem <textarea name="mensagem" maxlength="1000"></textarea></label>
  <input name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
  <button type="submit">Enviar</button>
</form>`;

export function FormulariosDoSite({ formularios, equipe }: { formularios: Formulario[]; equipe: Opcao[] }) {
  const [editando, setEditando] = useState<Formulario | 'novo' | null>(null);
  const [colar, setColar] = useState<Formulario | null>(null);
  return (
    <CrmCartao data-contract="ajustes-formularios" titulo="Formulário do site" acao={<Button size="sm" className={CRM_BOTAO} onClick={() => setEditando('novo')}><Plus aria-hidden /> Novo</Button>}>
      <p className="m-0 mb-2 text-sm text-muted-foreground">Quem preenche no seu site entra no funil com a origem da campanha. O mesmo contato não se repete.</p>
      {formularios.length === 0 && <p className="m-0 py-2 text-sm text-muted-foreground">Nenhum formulário ainda.</p>}
      <ul className="m-0 list-none divide-y divide-border p-0">
        {formularios.map((f) => (
          <Inline asChild key={f.id} justify="between" gap={3} wrap className="py-2.5"><li>
            <span className="min-w-0 flex-1 text-sm"><span className="font-medium">{f.nome}</span> {!f.ativo && <CrmPilula tom="mute">Desativado</CrmPilula>}
              <span className="block text-xs text-muted-foreground">Vai para {equipe.find((e) => e.value === String(f.owner_user_id))?.label ?? 'pessoa fora da equipe'}</span></span>
            <Inline gap={1}>
              {f.ativo && <Button variant="outline" size="sm" className={CRM_BOTAO} onClick={() => setColar(f)}><Copy aria-hidden /> Colar no site</Button>}
              <Button variant="ghost" size="sm" className={CRM_BOTAO} aria-label={`Editar ${f.nome}`} onClick={() => setEditando(f)}>Editar</Button>
            </Inline>
          </li></Inline>
        ))}
      </ul>
      {editando && <EditarFormulario f={editando === 'novo' ? null : editando} equipe={equipe} onFechar={() => setEditando(null)} />}
      {colar && (
        <CrmGaveta titulo="Colar no site" subtitulo="Entregue este código a quem cuida do seu site. O visual é o do próprio site." onFechar={() => setColar(null)}
          rodape={<><Button variant="outline" onClick={() => copiar(colar.endereco, 'Endereço copiado.')}>Só o endereço</Button><Button onClick={() => copiar(htmlDoFormulario(colar.endereco), 'Código copiado.')}><Copy aria-hidden /> Copiar o código</Button></>}>
          <div className="px-[18px] pb-4"><Textarea aria-label="Código do formulário" readOnly rows={12} className="font-mono text-xs" value={htmlDoFormulario(colar.endereco)} /></div>
        </CrmGaveta>
      )}
    </CrmCartao>
  );
}

function EditarFormulario({ f, equipe, onFechar }: { f: Formulario | null; equipe: Opcao[]; onFechar: () => void }) {
  const { ocupado, erros, enviar } = useEnviar();
  const [x, setX] = useState({ nome: f?.nome ?? '', owner_user_id: f ? String(f.owner_user_id) : '', obrigado_url: f?.obrigado_url ?? '', ativo: f?.ativo ?? true });
  const salvar = () => enviar('post', `/crm/vendas/ajustes/formularios${f ? `/${f.id}` : ''}`, { ...x, owner_user_id: Number(x.owner_user_id), obrigado_url: x.obrigado_url.trim() || null }, onFechar);
  return (
    <CrmGaveta titulo={f ? 'Formulário do site' : 'Novo formulário do site'} onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || !x.nome.trim() || !x.owner_user_id} onClick={salvar}>{ocupado ? 'Salvando…' : 'Salvar'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        <Campo id="fs-nome" rotulo="Nome" ajuda="Para você saber de qual página veio. Ex.: Página de contato" erro={erros.nome}><Input id="fs-nome" maxLength={80} value={x.nome} onChange={(e) => setX({ ...x, nome: e.target.value })} /></Campo>
        <Campo id="fs-dono" rotulo="Quem recebe" ajuda="Com “Distribuir contatos novos” ligado, vale a vez de cada um." erro={erros.owner_user_id}><Escolha id="fs-dono" valor={x.owner_user_id} opcoes={equipe} aoMudar={(v) => setX({ ...x, owner_user_id: v })} /></Campo>
        <Campo id="fs-obrigado" rotulo="Página de obrigado (opcional)" erro={erros.obrigado_url}><Input id="fs-obrigado" type="url" placeholder="https://" maxLength={255} value={x.obrigado_url} onChange={(e) => setX({ ...x, obrigado_url: e.target.value })} /></Campo>
        <Inline gap={2}><Switch id="fs-ativo" checked={x.ativo} onCheckedChange={(v) => setX({ ...x, ativo: v })} /><Label htmlFor="fs-ativo">Recebendo contatos</Label></Inline>
      </Stack>
    </CrmGaveta>
  );
}

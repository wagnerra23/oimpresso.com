// Cadastro e edição de usuário no drawer da tela Usuários (thread sistema/playbook/11).
// Substitui as Blades manage_user/create e manage_user/edit, que saíram.
//
// Carrega opções e dados por JSON (GET /users/create e GET /users/{id}/edit) e grava por JSON
// (POST /users, PUT /users/{id}). O update só mexe no que vem no corpo; o drawer manda o
// formulário inteiro, com os campos de RH quando o Essentials está ativo — o afterModelSaved
// dele sobrescreve esses campos com o que vier.

import { Fragment, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Checkbox } from '@/Components/ui/checkbox';
import { Badge } from '@/Components/ui/badge';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { FormGrid, FormSection } from '@/Components/ui/form-section';
import { Grid, Inline, Stack } from '@/Components/layout';
import { X } from 'lucide-react';
import { estaEscondido } from '@/Lib/campo-escondido';
import { pedirJson } from './pedirJson';

interface Opcao { id: number; nome: string }
interface Opcoes {
  funcoes: Opcao[];
  lojas: Opcao[];
  sufixo_usuario: string;
  rotulos: Record<string, string>;
  rh: null | { departamentos: Opcao[]; cargos: Opcao[]; locais: Opcao[]; componentes: Opcao[]; salario_oculto?: boolean };
}
interface RH {
  essentials_department_id: string; essentials_designation_id: string; location_id: string;
  essentials_salary: string; essentials_pay_period: string; pay_components: number[];
}
interface Dados {
  id: number; campos: Record<string, string>; ativo: boolean; login: boolean; usuario: string | null;
  funcao_id: number | null; todas_lojas: boolean; lojas: number[]; pin_ativo: boolean;
  contatos_selecionados: boolean; contatos: Opcao[]; rh: RH | null; voce: boolean;
}

const RH_VAZIO: RH = {
  essentials_department_id: '', essentials_designation_id: '', location_id: '',
  essentials_salary: '', essentials_pay_period: 'month', pay_components: [],
};
const BANCO = [
  ['account_holder_name', 'Titular da conta'], ['account_number', 'Número da conta'], ['bank_name', 'Banco'],
  ['bank_code', 'Código do banco'], ['branch', 'Agência'], ['tax_payer_id', 'CPF/CNPJ do titular'],
] as const;
const NENHUM = '__nenhum__';

function Campo({ id, rotulo, children, cheio }: { id: string; rotulo: string; children: ReactNode; cheio?: boolean }) {
  return (
    <Stack gap={1} className={cheio ? 'full-row' : undefined}>
      <Label htmlFor={id}>{rotulo}</Label>
      {children}
    </Stack>
  );
}

function Interruptor({ id, rotulo, ajuda, ligado, onMuda, desabilitado }: {
  id: string; rotulo: string; ajuda?: string; ligado: boolean; onMuda: (v: boolean) => void; desabilitado?: boolean;
}) {
  return (
    <Inline gap={3} align="start" className="full-row">
      <Switch id={id} variant="cowork" checked={ligado} onCheckedChange={onMuda} disabled={desabilitado} />
      <Stack gap={0}>
        <Label htmlFor={id} variant="shadcn">{rotulo}</Label>
        {ajuda && <span className="text-xs text-muted-foreground">{ajuda}</span>}
      </Stack>
    </Inline>
  );
}

/** Busca de contatos para "só vê os contatos escolhidos" (mesma rota do select2 da Blade). */
function ContatosEscolhidos({ valor, onMuda }: { valor: Opcao[]; onMuda: (v: Opcao[]) => void }) {
  const [termo, setTermo] = useState('');
  const [achados, setAchados] = useState<Opcao[]>([]);
  useEffect(() => {
    const t = termo.trim();
    if (t.length < 1) { setAchados([]); return; }
    const h = window.setTimeout(async () => {
      const r = await pedirJson<Array<{ id: number; text: string; supplier_business_name?: string }>>(
        `/contacts/customers?all_contact=true&q=${encodeURIComponent(t)}`,
      );
      setAchados((r.dados ?? []).slice(0, 8).map((c) => ({ id: Number(c.id), nome: c.supplier_business_name ? `${c.supplier_business_name} · ${c.text}` : c.text })));
    }, 250);
    return () => window.clearTimeout(h);
  }, [termo]);
  const escolhidos = new Set(valor.map((c) => c.id));
  return (
    <Stack gap={2} className="full-row">
      <Inline gap={1} wrap>
        {valor.length === 0 && <span className="text-xs text-muted-foreground">Nenhum contato escolhido.</span>}
        {valor.map((c) => (
          <Badge key={c.id} variant="outline">
            {c.nome}
            <button type="button" aria-label={`Tirar ${c.nome}`} className="ml-1" onClick={() => onMuda(valor.filter((x) => x.id !== c.id))}>
              <X className="size-3" />
            </button>
          </Badge>
        ))}
      </Inline>
      <Input value={termo} onChange={(e) => setTermo(e.target.value)} placeholder="Buscar cliente pelo nome…" aria-label="Buscar contato" />
      {achados.length > 0 && (
        <Stack gap={0} className="rounded-md border">
          {achados.filter((c) => !escolhidos.has(c.id)).map((c) => (
            <button key={c.id} type="button" className="px-3 py-2 text-left text-sm hover:bg-muted"
              onClick={() => { onMuda([...valor, c]); setTermo(''); }}>
              {c.nome}
            </button>
          ))}
        </Stack>
      )}
    </Stack>
  );
}

export default function UsuarioForm({ id, onFechar, onSalvo }: { id?: number; onFechar: () => void; onSalvo: (msg: string) => void }) {
  const novo = !id;
  const [opcoes, setOpcoes] = useState<Opcoes | null>(null);
  const [falhaCarga, setFalhaCarga] = useState<string | null>(null);
  const [campos, setCampos] = useState<Record<string, string>>({});
  const [ativo, setAtivo] = useState(true);
  const [login, setLogin] = useState(true);
  const [tinhaLogin, setTinhaLogin] = useState(false);
  const [usuario, setUsuario] = useState('');
  const [senha, setSenha] = useState('');
  const [confirma, setConfirma] = useState('');
  const [funcao, setFuncao] = useState('');
  const [todasLojas, setTodasLojas] = useState(true);
  const [lojas, setLojas] = useState<number[]>([]);
  const [pinAtivo, setPinAtivo] = useState(false);
  const [pin, setPin] = useState('');
  const [soContatos, setSoContatos] = useState(false);
  const [contatos, setContatos] = useState<Opcao[]>([]);
  const [rh, setRh] = useState<RH>(RH_VAZIO);
  const [voce, setVoce] = useState(false);
  const [mais, setMais] = useState(!novo);
  const [erro, setErro] = useState<string | null>(null);
  const [salvando, setSalvando] = useState(false);

  useEffect(() => {
    let vivo = true;
    (async () => {
      const r = await pedirJson<{ opcoes: Opcoes; usuario?: Dados }>(novo ? '/users/create' : `/users/${id}/edit`);
      if (!vivo) return;
      if (!r.ok || !r.dados) { setFalhaCarga(`Não foi possível abrir o formulário (HTTP ${r.status}).`); return; }
      setOpcoes(r.dados.opcoes);
      const u = r.dados.usuario;
      if (u) {
        setCampos(u.campos); setAtivo(u.ativo); setLogin(u.login); setTinhaLogin(u.login); setUsuario(u.usuario ?? '');
        setFuncao(u.funcao_id ? String(u.funcao_id) : ''); setTodasLojas(u.todas_lojas); setLojas(u.lojas);
        setPinAtivo(u.pin_ativo); setSoContatos(u.contatos_selecionados); setContatos(u.contatos);
        setRh(u.rh ?? RH_VAZIO); setVoce(u.voce);
      } else if (r.dados.opcoes.funcoes.length === 1) {
        setFuncao(String(r.dados.opcoes.funcoes[0]?.id ?? ''));
      }
    })();
    return () => { vivo = false; };
  }, [id, novo]);

  // Erro de uma tentativa anterior some assim que a pessoa mexe no formulário.
  useEffect(() => { setErro(null); }, [campos, funcao, login, senha, confirma, todasLojas, lojas]);

  const c = (k: string) => campos[k] ?? '';
  const muda = (k: string, v: string) => setCampos((s) => ({ ...s, [k]: v }));
  const pedeUsuario = login && !tinhaLogin;
  const pedeSenha = login && (novo || !tinhaLogin);

  const faltando = useMemo(() => {
    if (!c('first_name').trim()) return 'Informe o nome.';
    if (!c('email').trim()) return 'Informe o e-mail.';
    if (!funcao) return 'Escolha a função.';
    if (pedeSenha && senha.length < 8) return 'Defina a senha (mínimo 8 caracteres).';
    if (senha && senha !== confirma) return 'A confirmação não bate com a senha.';
    if (!todasLojas && lojas.length === 0) return 'Marque ao menos uma loja ou "Todas as lojas".';
    return null;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [campos, funcao, pedeSenha, senha, confirma, todasLojas, lojas]);

  const salvar = async () => {
    if (faltando || !opcoes) { setErro(faltando); return; }
    setSalvando(true); setErro(null);
    const corpo: Record<string, unknown> = {};
    Object.entries(campos).forEach(([k, v]) => { if (!k.startsWith('bank_details.')) corpo[k] = v.trim(); });
    corpo.bank_details = Object.fromEntries(BANCO.map(([k]) => [k, c(`bank_details.${k}`).trim()]));
    Object.assign(corpo, {
      is_active: ativo ? 'active' : 'inactive',
      allow_login: login ? 1 : 0,
      role: Number(funcao),
      access_all_locations: todasLojas ? 'access_all_locations' : '',
      location_permissions: todasLojas ? [] : lojas.map((l) => `location.${l}`),
      is_enable_service_staff_pin: pinAtivo ? 1 : 0,
      selected_contacts: soContatos ? 1 : 0,
      selected_contact_ids: soContatos ? contatos.map((x) => x.id) : [],
    });
    if (pinAtivo && pin) corpo.service_staff_pin = pin;
    if (pedeUsuario) corpo.username = usuario.trim();
    if (login && senha) { corpo.password = senha; corpo.password_confirmation = confirma; }
    if (opcoes.rh) Object.assign(corpo, rh);

    const r = await pedirJson<{ success: boolean; msg?: string }>(novo ? '/users' : `/users/${id}`, novo ? 'POST' : 'PUT', corpo);
    setSalvando(false);
    if (!r.dados?.success) { setErro(r.dados?.msg || `Não foi possível salvar (HTTP ${r.status}).`); return; }
    onSalvo(r.dados.msg || 'Usuário salvo.');
  };

  if (falhaCarga) return <p role="alert" className="p-5 text-sm text-destructive">{falhaCarga}</p>;
  if (!opcoes) return <p className="p-5 text-sm text-muted-foreground">Carregando…</p>;

  const texto = (k: string, rotulo: string, extra: { cheio?: boolean; tipo?: string; ph?: string } = {}) => (
    <Campo id={`usr-${k}`} rotulo={rotulo} cheio={extra.cheio}>
      <Input id={`usr-${k}`} type={extra.tipo ?? 'text'} value={c(k)} placeholder={extra.ph} onChange={(e) => muda(k, e.target.value)} />
    </Campo>
  );
  const escolha = (k: string, rotulo: string, itens: Array<[string, string]>, valor: string, onMuda: (v: string) => void) => (
    <Campo id={`usr-${k}`} rotulo={rotulo}>
      <Select value={valor || NENHUM} onValueChange={(v) => onMuda(v === NENHUM ? '' : v)}>
        <SelectTrigger id={`usr-${k}`} className="w-full"><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={NENHUM}>—</SafeSelectItem>
          {itens.map(([v, n]) => <SafeSelectItem key={v} value={v}>{n}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </Campo>
  );

  return (
    <Stack gap={0} data-contract="usuario-form">
      <Stack gap={5} className="p-5 text-sm">
        <FormSection title="Dados">
          <FormGrid>
            {texto('surname', 'Prefixo', { ph: 'Ex.: Sr., Dra.' })}
            {texto('first_name', 'Nome *')}
            {texto('last_name', 'Sobrenome')}
            {texto('email', 'E-mail *', { tipo: 'email', ph: 'nome@empresa.com.br' })}
            <Interruptor id="usr-ativo" rotulo="Ativo" ajuda="Inativo não entra no sistema; o histórico fica."
              ligado={ativo} onMuda={setAtivo} desabilitado={voce} />
          </FormGrid>
        </FormSection>

        <FormSection title="Acesso">
          <FormGrid>
            <Campo id="usr-funcao" rotulo="Função *">
              <Select value={funcao || NENHUM} onValueChange={(v) => setFuncao(v === NENHUM ? '' : v)}>
                <SelectTrigger id="usr-funcao" className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>
                  <SafeSelectItem value={NENHUM}>Escolha a função</SafeSelectItem>
                  {opcoes.funcoes.map((f) => <SafeSelectItem key={f.id} value={String(f.id)}>{f.nome}</SafeSelectItem>)}
                </SelectContent>
              </Select>
            </Campo>
            <span />
            <Interruptor id="usr-login" rotulo="Entra no sistema" ajuda="Sem login a pessoa existe só para venda, comissão e RH."
              ligado={login} onMuda={setLogin} desabilitado={voce} />
            {login && (
              <>
                {pedeUsuario ? (
                  <Campo id="usr-username" rotulo={`Usuário${opcoes.sufixo_usuario ? ` (termina em ${opcoes.sufixo_usuario})` : ''}`} cheio>
                    <Input id="usr-username" value={usuario} autoComplete="off" placeholder="Em branco: o sistema gera"
                      onChange={(e) => setUsuario(e.target.value.replace(/\s/g, ''))} />
                  </Campo>
                ) : (
                  <Campo id="usr-username-fixo" rotulo="Usuário" cheio>
                    <span id="usr-username-fixo" className="font-mono">@{usuario}</span>
                  </Campo>
                )}
                <Campo id="usr-senha" rotulo={pedeSenha ? 'Senha *' : 'Nova senha'}>
                  <Input id="usr-senha" type="password" autoComplete="new-password" value={senha}
                    placeholder={pedeSenha ? 'Mínimo 8 caracteres' : 'Em branco: mantém a atual'} onChange={(e) => setSenha(e.target.value)} />
                </Campo>
                <Campo id="usr-confirma-senha" rotulo="Confirmar senha">
                  <Input id="usr-confirma-senha" type="password" autoComplete="new-password" value={confirma} onChange={(e) => setConfirma(e.target.value)} />
                </Campo>
              </>
            )}
          </FormGrid>
          <Stack gap={2} className="pt-3">
            <Label variant="shadcn">Lojas que ele acessa</Label>
            <Inline gap={2}>
              <Checkbox id="usr-todas-lojas" checked={todasLojas} onCheckedChange={(v) => setTodasLojas(v === true)} />
              <Label htmlFor="usr-todas-lojas" variant="shadcn">Todas as lojas</Label>
            </Inline>
            {!todasLojas && (
              <Grid cols={2} gap={2}>
                {opcoes.lojas.map((l) => (
                  <Inline key={l.id} gap={2}>
                    <Checkbox id={`usr-loja-${l.id}`} checked={lojas.includes(l.id)}
                      onCheckedChange={(v) => setLojas((s) => (v === true ? [...s, l.id] : s.filter((x) => x !== l.id)))} />
                    <Label htmlFor={`usr-loja-${l.id}`} variant="shadcn">{l.nome}</Label>
                  </Inline>
                ))}
              </Grid>
            )}
          </Stack>
        </FormSection>

        {!mais && (
          <Inline>
            <Button type="button" variant="outline" size="sm" onClick={() => setMais(true)}>Vendas, dados pessoais, banco{opcoes.rh ? ' e RH' : ''}</Button>
          </Inline>
        )}

        {mais && (
          <>
            <FormSection title="Vendas">
              <FormGrid>
                {texto('cmmsn_percent', 'Comissão sobre a venda (%)', { ph: 'Ex.: 2,5' })}
                {texto('max_sales_discount_percent', 'Desconto máximo na venda (%)', { ph: 'Em branco: sem limite' })}
                <Interruptor id="usr-pin" rotulo="PIN de atendente" ajuda="Pede o PIN para identificar o atendente no PDV."
                  ligado={pinAtivo} onMuda={setPinAtivo} />
                {pinAtivo && (
                  <Campo id="usr-pin-valor" rotulo="PIN">
                    <Input id="usr-pin-valor" type="password" inputMode="numeric" autoComplete="off" value={pin}
                      placeholder={novo ? '' : 'Em branco: mantém o atual'} onChange={(e) => setPin(e.target.value)} />
                  </Campo>
                )}
                <Interruptor id="usr-contatos" rotulo="Só vê os clientes escolhidos" ajuda="Na venda, ele só enxerga os clientes da lista."
                  ligado={soContatos} onMuda={setSoContatos} />
                {soContatos && <ContatosEscolhidos valor={contatos} onMuda={setContatos} />}
              </FormGrid>
            </FormSection>

            <FormSection title="Dados pessoais">
              <FormGrid>
                {texto('dob', 'Nascimento', { tipo: 'date' })}
                {escolha('gender', 'Gênero', [['male', 'Masculino'], ['female', 'Feminino'], ['others', 'Outro']], c('gender'), (v) => muda('gender', v))}
                {escolha('marital_status', 'Estado civil', [['married', 'Casado(a)'], ['unmarried', 'Solteiro(a)'], ['divorced', 'Divorciado(a)']], c('marital_status'), (v) => muda('marital_status', v))}
                {texto('blood_group', 'Tipo sanguíneo')}
                {texto('contact_number', 'Celular')}
                {texto('alt_number', 'Outro telefone')}
                {texto('family_number', 'Telefone de um familiar')}
                {texto('guardian_name', 'Responsável')}
                {texto('id_proof_name', 'Documento (tipo)', { ph: 'Ex.: RG, CNH' })}
                {texto('id_proof_number', 'Documento (número)')}
                {texto('fb_link', 'Facebook')}
                {texto('twitter_link', 'X (Twitter)')}
                {texto('social_media_1', 'Rede social 1')}
                {texto('social_media_2', 'Rede social 2')}
                {(['custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4'] as const).map((k) => <Fragment key={k}>{texto(k, opcoes.rotulos[k] ?? k)}</Fragment>)}
                <Campo id="usr-permanent_address" rotulo="Endereço permanente" cheio>
                  <Textarea id="usr-permanent_address" rows={2} value={c('permanent_address')} onChange={(e) => muda('permanent_address', e.target.value)} />
                </Campo>
                <Campo id="usr-current_address" rotulo="Endereço atual" cheio>
                  <Textarea id="usr-current_address" rows={2} value={c('current_address')} onChange={(e) => muda('current_address', e.target.value)} />
                </Campo>
              </FormGrid>
            </FormSection>

            <FormSection title="Dados bancários">
              <FormGrid>{BANCO.map(([k, rotulo]) => <Fragment key={k}>{texto(`bank_details.${k}`, rotulo)}</Fragment>)}</FormGrid>
            </FormSection>

            {opcoes.rh && (
              <FormSection title="RH">
                <FormGrid>
                  {escolha('essentials_department_id', 'Departamento', opcoes.rh.departamentos.map((o) => [String(o.id), o.nome]), rh.essentials_department_id, (v) => setRh((s) => ({ ...s, essentials_department_id: v })))}
                  {escolha('essentials_designation_id', 'Cargo', opcoes.rh.cargos.map((o) => [String(o.id), o.nome]), rh.essentials_designation_id, (v) => setRh((s) => ({ ...s, essentials_designation_id: v })))}
                  {escolha('location_id', 'Local de trabalho', opcoes.rh.locais.map((o) => [String(o.id), o.nome]), rh.location_id, (v) => setRh((s) => ({ ...s, location_id: v })))}
                  {!opcoes.rh.salario_oculto && <Campo id="usr-salario" rotulo="Salário">
                    <Input id="usr-salario" inputMode="decimal" value={rh.essentials_salary} disabled={estaEscondido(rh.essentials_salary)}
                      onChange={(e) => setRh((s) => ({ ...s, essentials_salary: e.target.value.replace(/[^0-9.,]/g, '') }))} />
                  </Campo>}
                  {escolha('essentials_pay_period', 'Salário por', [['month', 'Mês'], ['week', 'Semana'], ['day', 'Dia']], rh.essentials_pay_period, (v) => setRh((s) => ({ ...s, essentials_pay_period: v })))}
                  {opcoes.rh.componentes.length > 0 && (
                    <Stack gap={2} className="full-row">
                      <Label variant="shadcn">Proventos e descontos</Label>
                      {opcoes.rh.componentes.map((o) => (
                        <Inline key={o.id} gap={2}>
                          <Checkbox id={`usr-pc-${o.id}`} checked={rh.pay_components.includes(o.id)}
                            onCheckedChange={(v) => setRh((s) => ({ ...s, pay_components: v === true ? [...s.pay_components, o.id] : s.pay_components.filter((x) => x !== o.id) }))} />
                          <Label htmlFor={`usr-pc-${o.id}`} variant="shadcn">{o.nome}</Label>
                        </Inline>
                      ))}
                    </Stack>
                  )}
                </FormGrid>
              </FormSection>
            )}
          </>
        )}
      </Stack>

      <Stack gap={2} className="sticky bottom-0 border-t bg-background px-5 py-3">
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        <Inline gap={2} justify="end">
          <Button variant="ghost" onClick={onFechar}>Cancelar</Button>
          <Button disabled={salvando} onClick={salvar}>{novo ? 'Cadastrar usuário' : 'Salvar'}</Button>
        </Inline>
      </Stack>
    </Stack>
  );
}

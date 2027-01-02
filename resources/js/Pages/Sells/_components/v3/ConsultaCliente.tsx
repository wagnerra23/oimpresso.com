/**
 * ConsultaCliente — o modal de 880px do passo 1, extra do preview `/sells/create-v3`.
 *
 * Porte de `prototipo-ui/cowork/Felipe/venda-v3/sells-create.jsx:515` (consulta) e `:544`
 * (cadastro mínimo). O domínio mora em `cliente-consulta-dominio.ts`.
 *
 * ⚠️ POR QUE O "NOVO CADASTRO" VEIO JUNTO, E NÃO FICOU DE FORA
 * O rodapé da consulta É o botão de novo cadastro — na fonte os dois modais são um
 * fluxo só. Portar a consulta e deixar o rodapé prometendo o que não abre criaria
 * exatamente o que o cabeçalho da Page recusa: "botão que promete e não entrega é
 * pior que botão ausente". Aqui ele entrega o que o preview inteiro entrega — o
 * cliente nasce **em memória** e volta já selecionado, do mesmo jeito que item,
 * parcela e comissão. Isso é simulação declarada, não persistência: a tela não grava
 * (Non-Goal do charter), e a fonte promete literalmente "o cliente volta já
 * selecionado na venda". O protótipo apenas fecha o modal sem selecionar nada —
 * cumprir a própria copy é o porte correto, não invenção.
 *
 * ⚠️ TIER 0 — VALOR: escolher cliente **não mexe em número**. O racional medido está
 * no cabeçalho de `cliente-consulta-dominio.ts`; aqui basta a consequência: este
 * componente não conhece preço, não recebe `itens` e não devolve nada além do
 * cadastro escolhido.
 *
 * FRONTEIRA (charter): cópia local em `_components/v3/`, sem importar nada de
 * `Sells/Create` nem de `Sells/_components` — é o que `UC-V303` prova a cada PR.
 */

import { useEffect, useMemo, useState } from 'react';

import { Grid, Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';

import {
  GRUPOS_DE_PRECO,
  GRUPO_PADRAO,
  cadastroMinimoValido,
  criarClienteDeCadastroMinimo,
  filtrarClientes,
  rotuloIcmsCurto,
  tomIcms,
  type ClienteConsulta,
} from './cliente-consulta-dominio';
import type { ClienteDaGravacao } from './cliente-gravacao-dominio';
import { Lbl, Pill } from './primitivos';
import { useCockpit } from './cockpit-portal';

/* ─── cadastro mínimo ─────────────────────────────────────────────────────── */

function NovoCliente({
  aberto,
  onFechar,
  onCriar,
  semGrupo = false,
  erro = null,
}: {
  aberto: boolean;
  onFechar: () => void;
  onCriar: (dados: { nome: string; doc: string; fone: string; grupo: string }) => void;
  /** Gravando: cliente novo nasce sem tabela de preço, então o grupo de cena não aparece. */
  semGrupo?: boolean;
  erro?: string | null;
}) {
  const cockpit = useCockpit();
  const [nome, setNome] = useState('');
  const [doc, setDoc] = useState('');
  const [fone, setFone] = useState('');
  const [grupo, setGrupo] = useState(GRUPO_PADRAO);

  const podeCriar = cadastroMinimoValido({ nome });

  const limpar = () => {
    setNome('');
    setDoc('');
    setFone('');
    setGrupo(GRUPO_PADRAO);
  };

  const fechar = () => {
    limpar();
    onFechar();
  };

  // Fechado de fora (cadastro gravado com sucesso): o próximo abre limpo.
  useEffect(() => {
    if (!aberto) limpar();
  }, [aberto]);

  return (
    <Dialog
      open={aberto}
      onOpenChange={(v) => {
        if (!v) fechar();
      }}
    >
      <DialogContent container={cockpit} className="venda-v3 sm:max-w-[560px]">
        <DialogHeader>
          <DialogTitle>Novo cliente — sem sair da venda</DialogTitle>
        </DialogHeader>

        <Grid gap={3} className="sm:grid-cols-2">
          <div>
            <Lbl>Nome / razão social</Lbl>
            <Input
              autoFocus
              value={nome}
              placeholder="Obrigatório"
              onChange={(e) => setNome(e.target.value)}
            />
          </div>
          <div>
            <Lbl>CPF / CNPJ</Lbl>
            <Input
              value={doc}
              placeholder="Opcional"
              onChange={(e) => setDoc(e.target.value)}
            />
          </div>
          <div>
            <Lbl>Telefone</Lbl>
            <Input
              value={fone}
              placeholder="(47) 9…"
              onChange={(e) => setFone(e.target.value)}
            />
          </div>
          {!semGrupo && (
          <div>
            <Lbl>Grupo de preço</Lbl>
            {/* `SafeSelectItem` e não `SelectItem`: opção com value vazio derruba o
                render inteiro do Radix (tela branca) — lápide de 2026-06-29. */}
            <Select value={grupo} onValueChange={setGrupo}>
              <SelectTrigger className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent container={cockpit}>
                {GRUPOS_DE_PRECO.map((g) => (
                  <SafeSelectItem key={g} value={g} className="text-[12.5px]">
                    {g}
                  </SafeSelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          )}
        </Grid>

        <p className="text-[11.5px] leading-snug text-muted-foreground">
          Cadastro mínimo: o cliente volta <b>já selecionado</b> na venda. Sem tabela de preço no
          cadastro, vale o <b>padrão do balcão</b> — nada é reprecificado por esta escolha.
        </p>

        {erro && (
          <span role="alert" className="text-[11.5px] text-destructive-fg">
            {erro}
          </span>
        )}

        <DialogFooter className="sm:justify-end">
          <Button type="button" variant="outline" size="sm" onClick={fechar}>
            Cancelar
          </Button>
          <Button
            type="button"
            size="sm"
            disabled={!podeCriar}
            onClick={() => {
              onCriar({ nome, doc, fone, grupo });
              // Gravando, o cadastro é assíncrono e pode falhar: os campos ficam até dar certo.
              if (!semGrupo) limpar();
            }}
          >
            Criar e selecionar
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/* ─── consulta ────────────────────────────────────────────────────────────── */

export default function ConsultaCliente({
  aberta,
  onFechar,
  clientes,
  selecionado,
  onEscolher,
  remoto,
}: {
  aberta: boolean;
  onFechar: () => void;
  clientes: ClienteConsulta[];
  /** Código do cliente já na venda — marca a linha, não filtra. */
  selecionado: string;
  onEscolher: (cliente: ClienteConsulta) => void;
  /**
   * Gravando (UC-V393/V394): a lista vem de `/contacts/customers` e o cadastro mínimo é gravado
   * de verdade. `criar` null = sem `customer.create`, e o "Novo cadastro" não aparece.
   */
  remoto?: {
    buscar: (termo: string, signal: AbortSignal) => Promise<ClienteDaGravacao[]>;
    criar: ((dados: { nome: string; doc: string; fone: string }) => Promise<ClienteDaGravacao>) | null;
    onEscolher: (cliente: ClienteDaGravacao) => void;
  };
}) {
  const cockpit = useCockpit();
  const [busca, setBusca] = useState('');
  const [novoAberto, setNovoAberto] = useState(false);
  const [doBanco, setDoBanco] = useState<ClienteDaGravacao[]>([]);
  const [erroNovo, setErroNovo] = useState<string | null>(null);
  /* O termo da última resposta: antes dela, a lista vazia é espera, e não "nenhum cliente" (UC-V479). */
  const [respondido, setRespondido] = useState('');

  const buscar = remoto?.buscar;
  useEffect(() => {
    if (!buscar || busca.trim().length < 2) {
      setDoBanco([]);
      return;
    }
    const ctrl = new AbortController();
    const t = setTimeout(() => {
      buscar(busca.trim(), ctrl.signal)
        .then(setDoBanco)
        .catch(() => {
          /* busca cancelada ou rede fora: fica a lista anterior */
        })
        .finally(() => {
          if (!ctrl.signal.aborted) setRespondido(busca.trim());
        });
    }, 250);
    return () => {
      clearTimeout(t);
      ctrl.abort();
    };
  }, [busca, buscar]);

  const encontrados = useMemo(
    () => (remoto ? doBanco.map((c) => c.consulta) : filtrarClientes(clientes, busca)),
    [remoto, doBanco, clientes, busca],
  );

  const escolher = (c: ClienteConsulta, i: number) => {
    const doCadastro = doBanco[i];
    if (remoto && doCadastro) remoto.onEscolher(doCadastro);
    else if (!remoto) onEscolher(c);
    setBusca('');
    onFechar();
  };

  return (
    <>
      <Dialog
        open={aberta}
        onOpenChange={(v) => {
          if (!v) onFechar();
        }}
      >
        <DialogContent container={cockpit} showCloseButton={false} className="venda-v3 max-h-[80vh] sm:max-w-[880px]">
          <DialogHeader>
            <DialogTitle>Consulta de clientes</DialogTitle>
          </DialogHeader>

          <Input
            autoFocus
            value={busca}
            onChange={(e) => setBusca(e.target.value)}
            placeholder="Buscar por nome, CNPJ/CPF, cidade ou código…"
          />

          <div className="min-h-0 flex-1 overflow-auto">
            <table className="w-full text-[12px]">
              <thead className="sticky top-0 bg-muted text-left text-[10px] leading-none tracking-[.05em] text-muted-foreground uppercase">
                <tr>
                  <th className="border-b border-border px-[10px] py-[7px] font-semibold">Código</th>
                  <th className="border-b border-border px-[10px] py-[7px] font-semibold">Nome / razão social</th>
                  <th className="border-b border-border px-[10px] py-[7px] font-semibold max-sm:hidden">CNPJ / CPF</th>
                  <th className="border-b border-border px-[10px] py-[7px] font-semibold max-sm:hidden">ICMS</th>
                  <th className="border-b border-border px-[10px] py-[7px] font-semibold max-sm:hidden">Cidade / UF</th>
                  <th className="border-b border-border px-[10px] py-[7px] font-semibold max-sm:hidden">Grupo</th>
                </tr>
              </thead>
              <tbody>
                {encontrados.map((c, i) => (
                  <tr
                    key={remoto ? (doBanco[i]?.id ?? c.cod) : c.cod}
                    className={'relative hover:bg-muted ' + (selecionado === c.cod ? 'bg-primary/10' : '')}
                  >
                    {/* Seis células de verdade, como a âncora (DataGrid do DS, densidade confortável).
                        A linha inteira é clicável por um <button> esticado sobre ela (o `after`
                        cobre a linha): o clique cai em qualquer ponto e o Tab + Enter seguem
                        funcionando — div com onClick não é alcançável por teclado. */}
                    <td className="border-b border-border/60 px-[10px] py-[9px] font-mono">
                      <button
                        type="button"
                        aria-label={`Escolher ${c.nome}`}
                        onClick={() => escolher(c, i)}
                        className="cursor-pointer text-left outline-none after:absolute after:inset-0 after:content-[''] focus-visible:after:ring-2 focus-visible:after:ring-ring"
                      >
                        {c.cod}
                      </button>
                    </td>
                    <td className="max-w-[240px] border-b border-border/60 px-[10px] py-[9px]">
                      <b className="block truncate text-[12.5px] font-semibold tracking-[-0.006em]">{c.nome}</b>
                      <small className="block truncate text-[11px] text-muted-foreground">
                        {c.ie !== '—' && c.ie !== 'ISENTO' ? `PJ · IE ${c.ie}` : 'PF'}
                      </small>
                      {/* No celular as colunas do documento e da cidade descem para cá, sem rolar para o lado. */}
                      <small className="text-[11px] text-muted-foreground sm:hidden">
                        {[c.doc, c.cidade === '—' ? '' : `${c.cidade}/${c.uf}`].filter((t) => t && t !== '—').join(' · ')}
                      </small>
                    </td>
                    <td className="whitespace-nowrap border-b border-border/60 px-[10px] py-[9px] font-mono max-sm:hidden">{c.doc}</td>
                    <td className="border-b border-border/60 px-[10px] py-[9px] max-sm:hidden">
                      <Pill tom={tomIcms(c.contrib)}>{rotuloIcmsCurto(c.contrib)}</Pill>
                    </td>
                    <td className="whitespace-nowrap border-b border-border/60 px-[10px] py-[9px] max-sm:hidden">
                      {c.cidade}/{c.uf}
                    </td>
                    <td className="border-b border-border/60 px-[10px] py-[9px] max-sm:hidden">
                      <Pill tom="primary">{c.grupo}</Pill>
                    </td>
                  </tr>
                ))}
                {encontrados.length === 0 && (!remoto || busca.trim().length >= 2) && (
                  <tr>
                    <td colSpan={6} className="px-3 py-6 text-center text-muted-foreground">
                      {remoto && respondido !== busca.trim() ? 'Buscando…' : `Nenhum cliente encontrado para “${busca}”.`}
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          <p className="text-[11.5px] leading-snug text-muted-foreground">
            Clique na linha para trazer o cliente — grupo de preço, prazo e endereço de entrega vêm
            do cadastro. A consulta só alcança cadastros desta empresa.
          </p>

          <DialogFooter className="sm:justify-start">
            <Inline gap={2} align="center" className="w-full flex-wrap">
              <span className="text-[11.5px] text-muted-foreground">
                {remoto ? (busca.trim().length < 2 ? 'Digite 2 letras para buscar nos cadastros desta empresa' : '') : `${clientes.length} cadastros ativos no business atual`}
              </span>
              <span className="ml-auto">
                <Inline gap={2} align="center">
                  <Button type="button" variant="outline" size="sm" onClick={onFechar}>
                    Fechar
                  </Button>
                  {(!remoto || remoto.criar) && (
                    <Button type="button" size="sm" onClick={() => setNovoAberto(true)}>
                      Novo cadastro
                    </Button>
                  )}
                </Inline>
              </span>
            </Inline>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <NovoCliente
        aberto={novoAberto}
        semGrupo={!!remoto}
        erro={erroNovo}
        onFechar={() => {
          setErroNovo(null);
          setNovoAberto(false);
        }}
        onCriar={(dados) => {
          if (remoto?.criar) {
            remoto
              .criar(dados)
              .then((c) => {
                setErroNovo(null);
                setNovoAberto(false);
                remoto.onEscolher(c);
                setBusca('');
                onFechar();
              })
              .catch((e: Error) => setErroNovo(e.message));
            return;
          }
          setNovoAberto(false);
          onEscolher(criarClienteDeCadastroMinimo(dados, clientes));
          setBusca('');
          onFechar();
        }}
      />
    </>
  );
}

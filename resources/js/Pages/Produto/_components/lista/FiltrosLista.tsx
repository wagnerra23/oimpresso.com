// Painel "Filtros" da lista de produtos — `Filtros` do protótipo (produto-blade.jsx) com as
// opções da lista Blade (index.blade.php): tipo, categoria, unidade, imposto, marca, local,
// situação e "Não para venda"; e os dois filtros de módulo que só existem para a empresa que
// tem o módulo — "Modelo do dispositivo" (assistência técnica), "WooCommerce habilitado" e
// "Natureza fiscal" (módulo Fiscal, UC-PIDX-31). "Falta NCM" (UC-PIDX-42) só aparece para a
// empresa que emite nota, a mesma condição da aba Fiscal do painel. "Uso" (UC-PIDX-44, CV1): Para vender,
// Material (entra em receita da Fabricação) ou Serviço (natureza fiscal) — só as opções que a empresa tem.

import { useState } from 'react';
import { Search } from 'lucide-react';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Checkbox } from '@/Components/ui/checkbox';
import { Button } from '@/Components/ui/button';
import { NATUREZAS_FISCAIS, SITUACOES, TIPOS_PRODUTO, USOS, type FiltrosLista, type Opcao, type OpcoesLista, type Uso } from './tipos';

// O Radix Select não aceita `value=""` (lápide §5 2026-06-29): "Todos" usa uma sentinela.
const TODOS = '__todos__';

type ChaveSelect = 'type' | 'category_id' | 'unit_id' | 'tax_id' | 'brand_id' | 'location_id' | 'active_state' | 'repair_model_id' | 'natureza_fiscal' | 'uso';

interface Props {
  filtros: FiltrosLista;
  opcoes: OpcoesLista;
  woocommerce: boolean;
  /** Empresa com o módulo Fiscal: mostra o filtro "Natureza fiscal" (UC-PIDX-31). */
  naturezaFiscal?: boolean;
  /** Empresa que emite nota: mostra o filtro "Falta NCM" (UC-PIDX-42). */
  emiteNota?: boolean;
  /** UC-PIDX-44: opções do filtro "Uso" que a empresa tem; com menos de duas, o filtro não aparece. */
  usos?: Uso[];
  aplicar: (patch: Partial<FiltrosLista>) => void;
  /** Onde os seletores abrem: o `.cockpit`, que entrega a fonte e os tokens (lápide §5 2026-10-19). */
  container?: HTMLElement | null;
  /**
   * UC-PIDX-55: em janela baixa o painel nasce recolhido, para a lista aparecer sem rolar, e a
   * escolha "Recolher"/"Expandir" fica guardada no navegador. Sem a opção, abre sempre (protótipo).
   */
  adaptarAltura?: boolean;
}

function Campo({
  rotulo,
  valor,
  opcoes,
  vazio,
  aoMudar,
  container,
}: {
  container: HTMLElement | null;
  rotulo: string;
  valor: string | null;
  opcoes: Opcao[];
  vazio: string;
  aoMudar: (v: string | null) => void;
}) {
  // Opção sem id viraria `value=""` e derrubaria o Select (lápide §5 2026-06-29).
  const validas = opcoes.filter((o) => o.id !== '');
  // `div`, não `label`: o Select do Radix é um botão, não um controle nativo — o nome acessível
  // vem do `aria-label` do gatilho.
  return (
    <div className="pb-fld">
      <span>{rotulo}</span>
      <Select value={valor ?? TODOS} onValueChange={(v) => aoMudar(v === TODOS ? null : v)}>
        <SelectTrigger aria-label={rotulo}>
          <SelectValue placeholder={vazio} />
        </SelectTrigger>
        <SelectContent container={container}>
          <SelectItem value={TODOS}>{vazio}</SelectItem>
          {validas.map((o) => (
            <SelectItem key={o.id} value={o.id}>
              {o.nome}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    </div>
  );
}

/** Onde fica a escolha "Recolher"/"Expandir" da pessoa (UC-PIDX-55). */
export const CHAVE_FILTROS_ABERTOS = 'oimpresso.produto.lista.filtros.aberto';

/**
 * Altura de janela a partir da qual o painel nasce aberto (UC-PIDX-55). Medido em produção em
 * 2026-12-04 (1280×800, empresa 1): com o painel aberto, a lista começava em 740px e nenhum produto
 * aparecia sem rolar. Com 1100px de altura cabem umas 6 linhas da lista abaixo do painel aberto.
 */
export const ALTURA_PARA_FILTROS_ABERTOS = 1100;

/** Estado inicial do painel: a escolha guardada vale; sem ela, abre só em janela alta. */
export function filtrosAbertosAoEntrar(adaptarAltura: boolean): boolean {
  if (!adaptarAltura) return true;
  try {
    const guardado = window.localStorage.getItem(CHAVE_FILTROS_ABERTOS);
    if (guardado === '1') return true;
    if (guardado === '0') return false;
  } catch {
    // Navegador sem localStorage (modo privado, bloqueado): segue pela altura.
  }
  return window.innerHeight >= ALTURA_PARA_FILTROS_ABERTOS;
}

export default function FiltrosListaProdutos({ filtros, opcoes, woocommerce, naturezaFiscal = false, emiteNota = false, usos = [], aplicar, container = null, adaptarAltura = false }: Props) {
  const [aberto, setAberto] = useState(() => filtrosAbertosAoEntrar(adaptarAltura));
  const alternar = () => {
    const proximo = !aberto;
    setAberto(proximo);
    if (!adaptarAltura) return;
    try {
      window.localStorage.setItem(CHAVE_FILTROS_ABERTOS, proximo ? '1' : '0');
    } catch {
      // Sem localStorage a escolha vale só nesta visita.
    }
  };
  const campo = (k: ChaveSelect) => (v: string | null) => aplicar({ [k]: v } as Partial<FiltrosLista>);

  return (
    <section className="pb-widget" data-contract="produto-filtros" aria-label="Filtros">
      <h3>
        <Search size={13} aria-hidden /> Filtros {!aberto && <span className="n">recolhidos</span>}
      </h3>
      <div className="pb-widget-b">
        <div className="pb-filters-h" style={{ marginBottom: aberto ? 12 : 0 }}>
          <span className="pb-help">
            Mesmos filtros do índice de produtos: tipo, categoria, unidade, {opcoes.impostos.length > 0 && 'imposto, '}marca, local e situação.
          </span>
          <Button variant="ghost" size="sm" onClick={alternar}>
            {aberto ? 'Recolher' : 'Expandir'}
          </Button>
        </div>
        {aberto && (
          <div className="pb-grid c4">
            <Campo container={container} rotulo="Tipo de produto" valor={filtros.type} opcoes={TIPOS_PRODUTO} vazio="Todos" aoMudar={campo('type')} />
            <Campo container={container} rotulo="Categoria" valor={filtros.category_id} opcoes={opcoes.categorias} vazio="Todas" aoMudar={campo('category_id')} />
            <Campo container={container} rotulo="Unidade" valor={filtros.unit_id} opcoes={opcoes.unidades} vazio="Todas" aoMudar={campo('unit_id')} />
            {/* Só com alíquota cadastrada: sem ela não há imposto para filtrar (decisão [F] 2026-10-26). */}
            {opcoes.impostos.length > 0 && (
              <Campo container={container} rotulo="Alíquota de imposto" valor={filtros.tax_id} opcoes={opcoes.impostos} vazio="Todos" aoMudar={campo('tax_id')} />
            )}
            <Campo container={container} rotulo="Marca" valor={filtros.brand_id} opcoes={opcoes.marcas} vazio="Todas" aoMudar={campo('brand_id')} />
            <Campo container={container} rotulo="Local do negócio" valor={filtros.location_id} opcoes={opcoes.locais} vazio="Todos" aoMudar={campo('location_id')} />
            <Campo container={container} rotulo="Situação" valor={filtros.active_state} opcoes={SITUACOES} vazio="Todos" aoMudar={campo('active_state')} />
            {/* UC-PIDX-44 (CV1): Material vem da Fabricação e Serviço da natureza fiscal; só com as duas pontas. */}
            {usos.length > 1 && (
              <Campo container={container} rotulo="Uso" valor={filtros.uso ?? null} opcoes={USOS.filter((u) => usos.includes(u.id))} vazio="Todos" aoMudar={campo('uso')} />
            )}
            {/* UC-PIDX-31: só com o módulo Fiscal. */}
            {naturezaFiscal && (
              <Campo container={container} rotulo="Mercadoria ou serviço" valor={filtros.natureza_fiscal} opcoes={NATUREZAS_FISCAIS} vazio="Todas" aoMudar={campo('natureza_fiscal')} />
            )}
            {opcoes.modelos_dispositivo && (
              <Campo
                container={container}
                rotulo="Modelo do dispositivo"
                valor={filtros.repair_model_id}
                opcoes={opcoes.modelos_dispositivo}
                vazio="Todos"
                aoMudar={campo('repair_model_id')}
              />
            )}
            <div className="pb-fld" style={{ justifyContent: 'flex-end' }}>
              <div className="pb-chk">
                <Checkbox
                  id="filtro-nao-para-venda"
                  checked={filtros.not_for_selling}
                  onCheckedChange={(v) => aplicar({ not_for_selling: v === true })}
                />
                <label htmlFor="filtro-nao-para-venda">
                  <b>Não para venda</b>
                </label>
              </div>
            </div>
            {emiteNota && (
              <div className="pb-fld" style={{ justifyContent: 'flex-end' }}>
                <div className="pb-chk">
                  <Checkbox
                    id="filtro-falta-ncm"
                    checked={filtros.falta_ncm === true}
                    onCheckedChange={(v) => aplicar({ falta_ncm: v === true })}
                  />
                  <label htmlFor="filtro-falta-ncm">
                    <b>Falta NCM</b>
                  </label>
                </div>
              </div>
            )}
            {woocommerce && (
              <div className="pb-fld" style={{ justifyContent: 'flex-end' }}>
                <div className="pb-chk">
                  <Checkbox
                    id="filtro-woocommerce"
                    checked={filtros.woocommerce_enabled}
                    onCheckedChange={(v) => aplicar({ woocommerce_enabled: v === true })}
                  />
                  <label htmlFor="filtro-woocommerce">
                    <b>WooCommerce habilitado</b>
                  </label>
                </div>
              </div>
            )}
          </div>
        )}
      </div>
    </section>
  );
}

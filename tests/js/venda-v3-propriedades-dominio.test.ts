/**
 * Venda V3 — testes de PROPRIEDADE do domínio de valor (parcelas · fechamento · arredondamento).
 *
 * POR QUE ESTE ARQUIVO EXISTE
 * Os specs vizinhos (`parcelas-dominio.test.ts`, `fechamento-dominio.test.ts`) provam
 * EXEMPLOS escolhidos à mão. Aqui cada teste afirma um INVARIANTE e o ataca com milhares
 * de entradas geradas — os casos que nenhum programador pensou em escrever. É o mesmo
 * método do piloto PHP `tests/Unit/Property/FsmAuthorizationFlagPropertyTest.php`
 * (US-TEST-001), trazido para o eixo VALOR, que é onde a REGRA MESTRE de
 * `memory/proibicoes.md` mais pesa (incidente `num_uf`, ROTA LIVRE, 2026-06-05).
 *
 * DOIS CAMINHOS, SEMPRE
 * O oráculo de cada propriedade é aritmética em CENTAVOS INTEIROS escrita aqui, a partir da
 * definição — nunca a própria função sob teste (lápide §5 2026-06-05, teste tautológico).
 *
 * SEM DEPENDÊNCIA NOVA
 * Gerador mulberry32 com semente fixa: a mesma rodada se repete em qualquer máquina e no CI.
 * Quando uma propriedade falha, a mensagem traz a semente e a entrada que a derrubou.
 * Para explorar outras sementes localmente: `PROP_SEED=123 npx vitest run <este arquivo>`.
 *
 * O que NÃO prova: a gravação no banco. A V3 ainda não persiste o plano de parcelas
 * (RUNBOOK-create-v3 §Preparação do fechamento); isto é o ensaio barato antes disso.
 */

import { describe, expect, it } from 'vitest';

import { arredondarTotal } from '@/Pages/Sells/_components/v3/config-business-dominio';
import {
  concluirComSt,
  conferirAdiantamento,
  prepararBaseFechamento,
  receberCotacaoSt,
  separarParcelas,
  type ConsultaSt,
} from '@/Pages/Sells/_components/v3/fechamento-dominio';
import { fmtBR, parseBR } from '@/Pages/Sells/_components/v3/numeros';
import {
  LANCAMENTOS,
  MAX_PARCELAS,
  RECEBIDA,
  diferencaParaOTotal,
  fechaNoTotal,
  mesmoDiaNoMes,
  ratear,
  type Parcela,
} from '@/Pages/Sells/_components/v3/parcelas-dominio';

/* ─── gerador determinístico ─────────────────────────────────────────────── */

const SEED = Number(process.env.PROP_SEED ?? 20261218);
const RODADAS = 2000;

function mulberry32(seed: number) {
  let a = seed >>> 0;
  return () => {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

type Gen = {
  int: (min: number, max: number) => number;
  /** Centavos inteiros com viés para as bordas (0, 1, valores com milhar, valores grandes). */
  centavos: (max?: number) => number;
  bool: () => boolean;
};

function gerador(seed: number): Gen {
  const r = mulberry32(seed);
  const int = (min: number, max: number) => min + Math.floor(r() * (max - min + 1));
  return {
    int,
    centavos: (max = 99_999_999) => {
      const faixa = int(0, 9);
      if (faixa === 0) return int(0, 3); // 0,00 · 0,01 · 0,02 · 0,03
      if (faixa === 1) return int(99_990, 100_010); // atravessa 1.000,00 — o separador de milhar
      if (faixa === 2) return max - int(0, 5);
      return int(0, max);
    },
    bool: () => r() < 0.5,
  };
}

function hash(s: string): number {
  let h = 2166136261;
  for (let i = 0; i < s.length; i++) h = Math.imul(h ^ s.charCodeAt(i), 16777619);
  return h >>> 0;
}

/** Roda `RODADAS` casos; na falha, a mensagem diz semente, rodada e entrada. */
function paraTodo<T>(nome: string, gerar: (g: Gen) => T, propriedade: (caso: T) => void) {
  const g = gerador(SEED ^ hash(nome));
  for (let i = 0; i < RODADAS; i++) {
    const caso = gerar(g);
    try {
      propriedade(caso);
    } catch (e) {
      throw new Error(
        `[${nome}] falhou na rodada ${i} (PROP_SEED=${SEED}) com ${JSON.stringify(caso)}:\n${(e as Error).message}`,
      );
    }
  }
}

/* ─── oráculo em centavos (caminho B) ────────────────────────────────────── */

const emCentavos = (reais: number) => Math.round(reais * 100);
const reais = (c: number) => c / 100;

function parcela(valor: number, lanc: string, num = 1): Parcela {
  return {
    k: num, num, de: 1, valor: fmtBR(valor), venc: '2026-12-18', pgto: null, tipo: 'PIX',
    lanc, plano: '', conta: '', doc: '', resp: '', hist: '',
  };
}

/* ─── propriedades ───────────────────────────────────────────────────────── */

describe('Venda V3 · propriedades do domínio de valor', () => {
  it('UC-V337 · parse pt-BR: o que a tela exibe volta como o mesmo valor (guard do num_uf)', () => {
    paraTodo('parse-roundtrip', (g) => g.centavos(), (c) => {
      // fmtBR insere milhar ("1.234,56"); parseBR não pode lê-lo como decimal nem inflar.
      expect(emCentavos(parseBR(fmtBR(reais(c))))).toBe(c);
    });
  });

  it('UC-V337 · parse pt-BR: decimal de máquina (`204.99605`) não é lido como milhar — o vetor do num_uf', () => {
    paraTodo(
      'parse-decimal-maquina',
      (g) => ({ inteiro: g.int(0, 999_999), frac: g.int(1, 99_999), casas: [1, 2, 4, 5][g.int(0, 3)]! }),
      ({ inteiro, frac, casas }) => {
        // Monta o texto à mão (caminho B): "<inteiro>.<casas dígitos>", nunca com 3 casas,
        // porque 3 dígitos depois do ponto É milhar por definição (regra perene do §5).
        const dec = String(frac % 10 ** casas).padStart(casas, '0');
        const texto = `${inteiro}.${dec}`;
        expect(parseBR(texto)).toBe(inteiro + Number(dec) / 10 ** casas);
      },
    );
  });

  it('UC-V330 · rateio: n parcelas que somam exatamente o total, diferença máxima de 1 centavo', () => {
    paraTodo('ratear', (g) => ({ c: g.centavos(), n: g.int(1, MAX_PARCELAS) }), ({ c, n }) => {
      const partes = ratear(reais(c), n).map(emCentavos);
      expect(partes).toHaveLength(n);
      expect(partes.reduce((s, p) => s + p, 0)).toBe(c);
      // Oráculo B: divisão inteira — cada parcela é ⌊c/n⌋ ou ⌊c/n⌋+1, e as maiores vêm primeiro.
      const base = Math.floor(c / n);
      partes.forEach((p, i) => expect(p).toBe(base + (i < c - base * n ? 1 : 0)));
    });
  });

  it('UC-V334 · o plano rateado fecha no total; mexer 1 centavo em qualquer parcela o abre', () => {
    paraTodo(
      'fecha-no-total',
      (g) => ({ c: g.centavos(), n: g.int(1, MAX_PARCELAS), alvo: g.int(0, MAX_PARCELAS - 1), sobe: g.bool() }),
      ({ c, n, alvo, sobe }) => {
        const valores = ratear(reais(c), n);
        const parcelas = valores.map((v, i) => parcela(v, LANCAMENTOS[0]!, i + 1));
        expect(fechaNoTotal(reais(c), parcelas)).toBe(true);
        expect(diferencaParaOTotal(reais(c), parcelas)).toBe(0);

        const i = alvo % n;
        const delta = sobe || emCentavos(valores[i]!) === 0 ? 1 : -1;
        const mexida = parcelas.map((p, j) => (j === i ? parcela(reais(emCentavos(valores[j]!) + delta), p.lanc) : p));
        expect(fechaNoTotal(reais(c), mexida)).toBe(false);
        // UC-V335: o sinal diz o lado — sobrou (negativo) ou falta (positivo).
        expect(emCentavos(diferencaParaOTotal(reais(c), mexida))).toBe(-delta);
      },
    );
  });

  it('CU-SELL-09 · separar parcelas: recebido + a receber = total, sem perder nem duplicar parcela', () => {
    paraTodo(
      'separar-parcelas',
      (g) => {
        const n = g.int(1, 12);
        return Array.from({ length: n }, () => ({ c: g.centavos(9_999_999), recebida: g.bool() }));
      },
      (linhas) => {
        const parcelas = linhas.map((l, i) => parcela(reais(l.c), l.recebida ? RECEBIDA : LANCAMENTOS[0]!, i + 1));
        const r = separarParcelas(parcelas);
        const pagoB = linhas.filter((l) => l.recebida).reduce((s, l) => s + l.c, 0);
        const previstoB = linhas.filter((l) => !l.recebida).reduce((s, l) => s + l.c, 0);
        expect(emCentavos(r.pago)).toBe(pagoB);
        expect(emCentavos(r.previsto)).toBe(previstoB);
        expect(r.recebidas.length + r.aReceber.length).toBe(parcelas.length);
        expect(r.recebidas.every((p) => p.lanc === RECEBIDA)).toBe(true);
        expect(r.aReceber.some((p) => p.lanc === RECEBIDA)).toBe(false);
      },
    );
  });

  it('UC-V392 · arredondamento: total = original + diferença, múltiplo do passo, nunca mais que meio passo', () => {
    paraTodo(
      'arredondar-total',
      (g) => ({ c: g.centavos(), passo: [0, 1, 5, 10, 25, 50, 100][g.int(0, 6)]! }),
      ({ c, passo }) => {
        const r = arredondarTotal(reais(c), reais(passo));
        const total = emCentavos(r.total);
        const dif = emCentavos(r.diferenca);
        expect(total).toBe(c + dif);
        if (passo === 0) {
          expect(dif).toBe(0);
          return;
        }
        expect(total % passo).toBe(0);
        expect(Math.abs(dif) * 2).toBeLessThanOrEqual(passo);
      },
    );
  });

  it('CU-SELL-12 · fechamento: despesa não entra na base do imposto e imposto desligado vale zero', () => {
    paraTodo(
      'despesa-fora-da-base',
      (g) => ({
        liquido: g.centavos(),
        aliquotaBp: g.int(0, 3000), // 0,00% a 30,00%
        frete: g.centavos(999_999),
        despesasA: Array.from({ length: g.int(0, 4) }, () => g.centavos(999_999)),
        despesasB: Array.from({ length: g.int(0, 4) }, () => g.centavos(999_999)),
      }),
      ({ liquido, aliquotaBp, frete, despesasA, despesasB }) => {
        const montar = (despesas: number[], desligado: boolean) => prepararBaseFechamento({
          liquido: reais(liquido),
          imposto: { id: 7, aliquota: aliquotaBp / 100 },
          impostoDesligado: desligado,
          frete: reais(frete),
          despesas: despesas.map((v, i) => ({ descricao: `D${i + 1}`, valor: reais(v) })),
        });
        expect(montar(despesasA, false).imposto).toBe(montar(despesasB, false).imposto);
        expect(montar(despesasA, true).imposto).toBe(0);
        expect(montar(despesasA, true).campos.tax_rate_id).toBeNull();
        // Sem imposto, o total é a soma exata das partes — oráculo em centavos.
        const somaDespesas = despesasA.reduce((s, v) => s + v, 0);
        expect(emCentavos(montar(despesasA, true).totalSemSt)).toBe(liquido + frete + somaDespesas);
      },
    );
  });

  /*
   * ⚠️ DEFEITO CONHECIDO — `it.fails` até decisão [W] (REGRA MESTRE: mexe em VALOR).
   * Achado por esta propriedade em 2026-12-18, não por leitura. `prepararBaseFechamento`
   * arredonda o imposto sozinho (`submitSafe(imposto)`, com EPSILON) mas soma o imposto
   * BRUTO no total. Quando o imposto cai em meio centavo exato, os dois lados arredondam
   * para lados opostos: líquido 6,52 a 12,5% → imposto exibido 0,82, total 7,33 (as partes
   * somam 7,34). Medido: 560 de 171.432 combinações (0,33%). NF-e com total ≠ soma das
   * partes é rejeição na SEFAZ. Hoje NENHUMA tela consome esta função (git grep, 2026-12-18),
   * então não há venda afetada. Quando o fechamento for corrigido, este teste fica
   * VERMELHO de propósito: troque `it.fails` por `it`.
   */
  it.fails('CU-SELL-12 · fechamento com imposto: imposto + partes exibidas somam o total, sem centavo órfão', () => {
    paraTodo(
      'total-fecha-com-imposto',
      (g) => ({
        liquido: g.centavos(),
        aliquotaBp: g.int(0, 3000),
        frete: g.centavos(999_999),
        despesas: Array.from({ length: g.int(0, 4) }, () => g.centavos(999_999)),
      }),
      ({ liquido, aliquotaBp, frete, despesas }) => {
        const r = prepararBaseFechamento({
          liquido: reais(liquido),
          imposto: { id: 7, aliquota: aliquotaBp / 100 },
          impostoDesligado: false,
          frete: reais(frete),
          despesas: despesas.map((v, i) => ({ descricao: `D${i + 1}`, valor: reais(v) })),
        });
        // Oráculo B: imposto = líquido × alíquota, arredondado meio-para-cima em centavos inteiros.
        const impostoB = Math.floor((liquido * aliquotaBp + 5000) / 10000);
        expect(emCentavos(r.imposto)).toBe(impostoB);
        // O que a tela mostra (imposto, frete, despesas) tem de somar o total gravado.
        expect(emCentavos(r.totalSemSt)).toBe(liquido + emCentavos(r.imposto) + frete + emCentavos(r.despesas));
      },
    );
  });

  it('UC-VST-02 · ST entra uma vez: final − arredondamento = base sem ST + ST', () => {
    paraTodo(
      'st-uma-vez',
      (g) => ({ base: g.centavos(), st: g.centavos(9_999_999), passo: [0, 5, 10, 50][g.int(0, 3)]! }),
      ({ base, st, passo }) => {
        const consulta: ConsultaSt = {
          location_id: 1, contact_id: 2, itens: [{ variation_id: 3, quantidade: 1, valor_unitario: reais(base) }],
          total_sem_st: reais(base), frete: 0,
        };
        const stTexto = `${Math.floor(st / 100)}.${String(st % 100).padStart(2, '0')}`;
        const r = concluirComSt(consulta, receberCotacaoSt(consulta, { icms_st: stTexto }), reais(passo));
        const arred = emCentavos(r.round_off_amount ?? 0);
        expect(emCentavos(r.icms_st_valor)).toBe(st);
        expect(emCentavos(r.final_total) - arred).toBe(base + st);
        if (passo === 0) expect(r.round_off_amount).toBeUndefined();
      },
    );
  });

  it('Fechamento · adiantamento aceito se e somente se cabe no saldo do cliente e no que falta receber', () => {
    paraTodo(
      'adiantamento',
      (g) => ({ valor: g.centavos(999_999), saldo: g.centavos(999_999), falta: g.centavos(999_999) }),
      ({ valor, saldo, falta }) => {
        const cabe = valor <= Math.min(saldo, falta);
        if (cabe) expect(emCentavos(conferirAdiantamento(reais(valor), reais(saldo), reais(falta)))).toBe(valor);
        else expect(() => conferirAdiantamento(reais(valor), reais(saldo), reais(falta))).toThrow('saldo');
      },
    );
  });

  it('UC-V332 · mesmo dia do mês: avança exatamente k meses e grampeia no último dia do mês curto', () => {
    paraTodo(
      'mesmo-dia-no-mes',
      (g) => ({ ano: g.int(2020, 2035), mes: g.int(0, 11), dia: g.int(1, 31), k: g.int(0, MAX_PARCELAS) }),
      ({ ano, mes, dia, k }) => {
        const ultimo = (a: number, m: number) => new Date(a, m + 1, 0).getDate();
        const base = new Date(ano, mes, Math.min(dia, ultimo(ano, mes)));
        const d = mesmoDiaNoMes(base, k);
        const mesesB = ano * 12 + mes + k;
        const anoB = Math.floor(mesesB / 12);
        const mesB = mesesB % 12;
        expect(d.getFullYear()).toBe(anoB);
        expect(d.getMonth()).toBe(mesB);
        expect(d.getDate()).toBe(Math.min(base.getDate(), ultimo(anoB, mesB)));
      },
    );
  });
});

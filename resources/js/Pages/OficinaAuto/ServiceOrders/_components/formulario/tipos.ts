// Formas compartilhadas pela Nova OS e pela edição (Services/FormularioDaOs.php).

export interface VeiculoOpcao {
  id: number;
  plate: string;
  secondary_plate: string | null;
  vehicle_type: string;
  /** Marca e modelo, ou o tipo por extenso. */
  nome?: string | null;
  /** Dono no cadastro do veículo. */
  contact_id?: number | null;
  cliente?: string | null;
}

/** Por id de veículo. Chega depois da tela (prop adiada). */
export interface Historico {
  km: Record<string, number>;
  aberta: Record<string, number>;
}

export interface Opcoes {
  mecanicos: { id: number; nome: string }[];
  /** Boxes cadastrados na Gestão. Vazio = a empresa não cadastra, o campo aceita texto. */
  boxes: string[];
  boxes_usados: string[];
}

export type Erros = Record<string, string | undefined>;

/** Só os dígitos: aceita "45.000" colado e guarda 45000. */
export const soDigitos = (texto: string) => texto.replace(/\D/g, '');

/**
 * Data do servidor (UTC) para o campo de data e hora, no relógio de quem usa. `toISOString()` devolvia
 * a hora em UTC: abrir e salvar a OS empurrava as datas para a frente.
 */
export function paraCampoDeData(valor: string | null): string {
  if (!valor) return '';
  const d = new Date(valor);
  if (Number.isNaN(d.getTime())) return '';
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
}

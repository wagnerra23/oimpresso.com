// A cobrança da OS da oficina, com o motivo de ainda não haver uma (UC-OSH-27). Página e gaveta.
import { CobrancaDaOs } from '@/Pages/Repair/_components/CobrancaDaOs';
import { motivoSemVenda, type CobrancaDaOficina } from './avisoDaCobranca';

export function CobrancaOficina({ cobranca }: { cobranca: CobrancaDaOficina }) {
  return (
    <CobrancaDaOs
      cobranca={cobranca}
      semVenda={motivoSemVenda(cobranca)}
      semValor="A OS foi concluída sem peça nem mão de obra: o valor da cobrança ficou zerado."
    />
  );
}

{{-- UC-VLOJ-590 e 592: a conta da multa e dos juros antes de receber. Só com a chave juros_no_crediario ligada. --}}
@php $rs = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.'); $com = $atraso['multa'] + $atraso['juros']; @endphp
@if($com > 0)
<div class="clearfix"></div>
<div class="col-md-12" id="atraso_da_loja">
  <div class="well well-sm">
    @foreach($atraso['parcelas'] as $p)
      @if($p['multa'] + $p['juros'] > 0)
        Vencida em {{ \Carbon\Carbon::parse($p['vencimento'])->format('d/m/Y') }}, há {{ $p['dias'] }} {{ $p['dias'] === 1 ? 'dia' : 'dias' }}:
        {{ $rs($p['principal']) }} + {{ $rs($p['multa']) }} de multa + {{ $rs($p['juros']) }} de juros = {{ $rs($p['total']) }}<br>
      @endif
    @endforeach
    <strong>Devido hoje: {{ $rs($atraso['total']) }}</strong>
    @can(\App\Services\Loja\CobrancaDoAtraso::PERMISSAO_DISPENSAR)
      <br><label><input type="checkbox" name="dispensar_acrescimo" value="1" data-com="{{ app(\App\Utils\Util::class)->num_f($atraso['total']) }}" data-sem="{{ app(\App\Utils\Util::class)->num_f($atraso['principal']) }}"
        onchange="this.form.elements['amount'].value = this.checked ? this.dataset.sem : this.dataset.com"> Dispensar multa e juros ({{ $rs($com) }})</label>
    @endcan
  </div>
</div>
@endif

<table class="bloco">
    @if ($p === null)
        <tr><td class="tit centro">{{ $vazio }}</td></tr>
    @else
        <tr>
            <td class="tit" style="width: 25%;">{{ $titulo }}</td>
            <td style="width: 25%;"><span class="rot">CNPJ / CPF / NIF</span><br>{{ $p['documento'] }}</td>
            <td style="width: 25%;"><span class="rot">Indicador Municipal (Inscrição)</span><br>{{ $p['im'] }}</td>
            <td style="width: 25%;"><span class="rot">Telefone</span><br>{{ $p['fone'] }}</td>
        </tr>
        <tr>
            <td colspan="2"><span class="rot">Nome / Nome Empresarial</span><br>{{ $p['nome'] }}</td>
            <td><span class="rot">Município / Sigla UF</span><br>{{ $p['municipio'] }}</td>
            <td><span class="rot">Código IBGE / CEP</span><br>{{ $p['ibge'] }}</td>
        </tr>
        <tr>
            <td colspan="2"><span class="rot">Endereço</span><br>{{ $p['endereco'] }}</td>
            <td colspan="2"><span class="rot">E-mail</span><br>{{ $p['email'] }}</td>
        </tr>
        @isset($p['simples'])
            <tr>
                <td colspan="2"><span class="rot">Simples Nacional na Data de Competência</span><br>{{ $p['simples'] }}</td>
                <td colspan="2"><span class="rot">Regime de Apuração Tributária pelo SN</span><br>{{ $p['apuracao'] }}</td>
            </tr>
        @endisset
    @endif
</table>

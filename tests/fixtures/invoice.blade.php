<!doctype html>
<html><head><style>
body { font-family: Go; font-size: 11pt; color: #222 }
h1 { font-size: 24pt }
table { border-collapse: collapse; width: 100% }
th, td { border: 1pt solid #ccc; padding: 6pt; text-align: left }
th { background: #eee }
.amount { text-align: right }
</style></head><body>
<h1>Invoice {{ $number }}</h1>
<p>Customer: {{ $customer }}</p>
<table><thead><tr><th>Description</th><th>Amount</th></tr></thead><tbody>
@foreach ($items as $item)
<tr><td>{{ $item['description'] }}</td><td class="amount">{{ $item['amount'] }}</td></tr>
@endforeach
</tbody></table>
</body></html>

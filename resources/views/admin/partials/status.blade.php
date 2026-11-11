<span class="status-pill status-{{ $status }}"><span aria-hidden="true">●</span> {{ ['sent'=>'Sent to carrier','unknown'=>'Needs review'][$status] ?? ucfirst($status) }}</span>

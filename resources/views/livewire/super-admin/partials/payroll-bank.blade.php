<section class="pr-card">
    <div class="pr-h"><x-icon name="building-library" /><div><h3>Bank Details</h3><small>Where the salary goes</small></div></div>
    <dl class="pr-dl">
        @foreach (['Bank' => $of->bank_name, 'Account holder' => $of->bank_holder_name, 'Account no.' => $of->bank_account_no, 'IFSC' => $of->bank_ifsc, 'Branch' => $of->bank_branch] as $label => $value)
            <div><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
        @endforeach
    </dl>
</section>

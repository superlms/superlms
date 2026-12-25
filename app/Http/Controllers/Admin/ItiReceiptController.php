<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Iti\ItiFeePayment;
use Illuminate\Support\Facades\Auth;

class ItiReceiptController extends Controller
{
    /** The printable A5 receipt of an ITI fee payment, under the ITI's own name and logo. */
    public function show($organization, $id)
    {
        $orgId   = (int) Auth::user()->organization_id;
        $payment = ItiFeePayment::with(['student.institute', 'student.trade', 'organization'])->where('organization_id', $orgId)->findOrFail($id);
        abort_unless($payment->student, 404);

        // Paid up to and with this receipt, by year, so an old one reads as it did.
        $paidThrough = ItiFeePayment::where('iti_student_id', $payment->iti_student_id)
            ->where(fn ($q) => $q->where('payment_date', '<', $payment->payment_date)
                ->orWhere(fn ($s) => $s->where('payment_date', $payment->payment_date)->where('id', '<=', $payment->id)))
            ->groupBy('year')->selectRaw('year, sum(amount) as total')->pluck('total', 'year');

        return view('admin.iti-receipt', [
            'payment'     => $payment,
            'student'     => $payment->student,
            'org'         => $payment->organization,
            'iti'         => $payment->student->institute,
            'years'       => $payment->student->ledger(),
            'paidThrough' => $paidThrough,
        ]);
    }
}

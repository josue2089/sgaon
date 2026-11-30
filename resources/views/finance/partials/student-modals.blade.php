{{-- Elegir alumno, o nuevo cargo y registrar pago del alumno elegido. #559 --}}
@unless($focusStudent)
    <x-ui.modal id="finance-pick-student" title="¿Para qué alumno?" subtitle="Busca por nombre, cédula o representante." size="md">
        @include('partials.layout.student-search', ['searchId' => 'finance-pick', 'resultUrl' => route('finance.index', ['student_id' => '__ID__', 'open' => '__INTENT__', 'tab' => $tab])])
    </x-ui.modal>
@else
    <x-ui.modal id="finance-charge-modal" title="Nuevo cargo" subtitle="A nombre de {{ $focusStudent->full_name }}" size="md"
        :data-open-on-load="($reopen === 'finance-charge-modal' || ($openModal === 'charge' && ! session('success'))) ? '1' : null">
        @include('partials.finance.register-charge-form', [
            'formAction' => route('finance.charges.store'),
            'formId' => 'finance-charge-form',
            'lockStudent' => true,
            'studentId' => $focusStudent->id,
            'students' => $students,
            'enrollments' => $enrollments,
            'focusStudentId' => $focusStudentId,
        ])
    </x-ui.modal>
    <x-ui.modal id="finance-payment-modal" title="Registrar pago" subtitle="A nombre de {{ $focusStudent->full_name }}" size="lg"
        :data-open-on-load="($reopen === 'finance-payment-modal' || ($openModal === 'payment' && ! session('success'))) ? '1' : null">
        @include('partials.finance.register-payment-form', [
            'formAction' => route('finance.payments.store'),
            'formId' => 'finance-payment-form',
            'prefix' => 'finance-payment',
            'lockStudent' => true,
            'studentId' => $focusStudent->id,
            'students' => $students,
            'charges' => $payableCharges,
            'paymentMethods' => $paymentMethods,
            'bcvRate' => $bcvRate,
            'bcvEurRate' => $bcvEurRate,
            'focusStudentId' => $focusStudentId,
        ])
    </x-ui.modal>
@endunless

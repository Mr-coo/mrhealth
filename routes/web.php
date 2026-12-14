<?php

use App\Livewire\Auth\Login;
use App\Livewire\Cashier;
use App\Livewire\Exam;
use App\Livewire\Master;
use App\Livewire\Patients;
use App\Livewire\Pharmacy;
use App\Livewire\Registration;
use App\Models\Invoice;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect(Auth::check() ? '/dashboard' : '/login'));

Route::get('/login', Login::class)->middleware('guest')->name('login');

Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect('/login');
})->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::view('/dashboard', 'pages.dashboard')->name('dashboard');

    Route::middleware('role:admin|pendaftaran')->group(function () {
        Route::get('/patients/create', Patients\Form::class)->name('patients.create');
        Route::get('/patients/{patient}/edit', Patients\Form::class)->name('patients.edit');
    });

    Route::middleware('role:admin|pendaftaran|dokter|perawat')->group(function () {
        Route::get('/patients', Patients\Index::class)->name('patients.index');
        Route::get('/patients/{patient}', Patients\Show::class)->name('patients.show');
    });

    Route::get('/registration', Registration\Create::class)->middleware('role:admin|pendaftaran')->name('registration.create');
    Route::get('/queue', Registration\Queue::class)->middleware('role:admin|pendaftaran|dokter|perawat')->name('registration.queue');

    Route::middleware('role:admin|dokter|perawat')->prefix('exam')->name('exam.')->group(function () {
        Route::get('/', Exam\Worklist::class)->name('worklist');
        Route::get('/{visit}', Exam\Form::class)->name('form');
    });

    Route::middleware('role:admin|farmasi')->prefix('pharmacy')->name('pharmacy.')->group(function () {
        Route::get('/', Pharmacy\Queue::class)->name('queue');
        Route::get('/purchases', Pharmacy\Purchases::class)->name('purchases');
        Route::get('/stock', Pharmacy\Stock::class)->name('stock');
    });

    Route::middleware('role:admin|kasir')->prefix('cashier')->name('cashier.')->group(function () {
        Route::get('/', Cashier\Queue::class)->name('queue');
        Route::get('/invoices/{invoice}', Cashier\InvoiceShow::class)->name('invoice');
        Route::get('/invoices/{invoice}/print', fn (Invoice $invoice) => view('print.invoice', [
            'invoice' => $invoice->load(['items', 'payment', 'visit.patient', 'visit.poli', 'visit.practitioner']),
            'clinic' => Setting::get('clinic_name', 'MrHealth'),
        ]))->name('invoice.print');
    });
    Route::get('/cashier/bpjs-settlements', Cashier\BpjsSettlements::class)
        ->middleware('role:admin|kasir|akuntansi')->name('cashier.bpjs-settlements');

    Route::middleware('role:admin')->prefix('master')->name('master.')->group(function () {
        Route::get('/medicines', Master\Medicines::class)->name('medicines');
        Route::get('/services', Master\Services::class)->name('services');
        Route::get('/practitioners', Master\Practitioners::class)->name('practitioners');
        Route::get('/polis', Master\Polis::class)->name('polis');
    });
});

<?php
namespace App\Http\Controllers;
use App\Models\Customer;
use App\Services\ErpNextService;
use Illuminate\Http\Request;

class CustomerController extends Controller {
    public function index(Request $request) {
        $query = Customer::query();
        if ($request->search) $query->search($request->search);
        $customers = $query->latest()->paginate(20);
        return view('customers.index', compact('customers'));
    }

    public function store(Request $request) {
        $data = $request->validate([
            'name'=>'required|string|max:255',
            'email'=>'nullable|email',
            'phone'=>'nullable|string',
            'address'=>'nullable|string',
        ]);
        $data['name'] = trim(preg_replace('/\s+/u', ' ', $data['name']));
        $data['phone'] = isset($data['phone']) ? (trim($data['phone']) ?: null) : null;

        // Customer tidak boleh dobel: identitasnya nomor telepon + nama.
        $existing = Customer::findDuplicate($data['name'], $data['phone']);
        if ($existing) {
            return $this->duplicateResponse($request, $existing);
        }

        $data['code'] = Customer::generateCode();
        try {
            $customer = Customer::create($data);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // Dua permintaan bersamaan: yang kalah memakai customer milik yang menang.
            $existing = Customer::findDuplicate($data['name'], $data['phone']);
            if (! $existing) {
                throw $e;
            }

            return $this->duplicateResponse($request, $existing);
        }
        // Customer baru langsung dikirim ke ERP HPY. Bila ERP tidak terjangkau (offline),
        // customer tetap tersimpan dan disusulkan otomatis saat transaksinya di-sync.
        $erp = $this->pushToErp($customer);
        $message = $erp['synced']
            ? "Customer berhasil ditambahkan dan terkirim ke ERP HPY ({$customer->erp_customer_name})."
            : 'Customer berhasil ditambahkan. Belum terkirim ke ERP HPY, akan disusulkan otomatis. '.$erp['error'];

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'customer' => $customer,
                'message' => $message,
                'erp_synced' => $erp['synced'],
                'erp_customer_name' => $customer->erp_customer_name,
            ]);
        }

        return redirect()->route('customers.index')->with($erp['synced'] ? 'success' : 'error', $message);
    }

    public function update(Request $request, Customer $customer) {
        $data = $request->validate([
            'name'=>'required|string',
            'email'=>'nullable|email',
            'phone'=>'nullable|string',
            'address'=>'nullable|string',
        ]);
        $data['name'] = trim(preg_replace('/\s+/u', ' ', $data['name']));
        $data['phone'] = isset($data['phone']) ? (trim($data['phone']) ?: null) : null;

        $existing = Customer::findDuplicate($data['name'], $data['phone'], $customer->id);
        if ($existing) {
            return redirect()->route('customers.index')
                ->with('error', "Tidak disimpan: nama dan nomor telepon itu sudah dipakai customer {$existing->code} ({$existing->name}).");
        }

        $customer->update($data);
        return redirect()->route('customers.index')->with('success','Customer berhasil diperbarui!');
    }

    /**
     * Kirim customer ke ERP HPY. Tidak pernah melempar error: gagal kirim tidak boleh
     * membatalkan penyimpanan customer di POS.
     *
     * @return array{synced: bool, error: string}
     */
    private function pushToErp(Customer $customer): array
    {
        try {
            $erp = app(ErpNextService::class);
            if (! $erp->quickPing()) {
                return ['synced' => false, 'error' => 'ERP HPY tidak terjangkau.'];
            }
            $result = $erp->pushCustomer($customer);
            $customer->refresh();

            return ['synced' => (bool) ($result['success'] ?? false) && ! empty($customer->erp_customer_name),
                'error' => (string) ($result['error'] ?? '')];
        } catch (\Throwable $e) {
            return ['synced' => false, 'error' => $e->getMessage()];
        }
    }

    /** Jawaban saat customer dengan nama + telepon yang sama sudah ada. */
    private function duplicateResponse(Request $request, Customer $existing)
    {
        // Sudah ada di POS tapi belum di ERP HPY → susulkan sekarang.
        if (empty($existing->erp_customer_name)) {
            $this->pushToErp($existing);
        }

        $message = "Customer sudah terdaftar sebagai {$existing->code} ({$existing->name}"
            .($existing->phone ? ", {$existing->phone}" : '').'). Tidak dibuat dobel.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'duplicate' => true,
                'message' => $message,
                'customer' => $existing,
            ]);
        }

        return redirect()->route('customers.index')->with('error', $message);
    }

    public function destroy(Customer $customer) {
        $customer->delete();
        return response()->json(['success'=>true]);
    }

    public function search(Request $request) {
        $customers = Customer::where('is_active',true)->search($request->q ?? '')->limit(10)
            ->get(['id','code','name','phone','email','loyalty_points']);
        return response()->json($customers);
    }
}

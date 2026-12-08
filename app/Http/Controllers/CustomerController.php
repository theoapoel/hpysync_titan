<?php
namespace App\Http\Controllers;
use App\Models\Customer;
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
        if ($request->expectsJson()) return response()->json(['success'=>true,'customer'=>$customer]);
        return redirect()->route('customers.index')->with('success','Customer berhasil ditambahkan!');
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

    /** Jawaban saat customer dengan nama + telepon yang sama sudah ada. */
    private function duplicateResponse(Request $request, Customer $existing)
    {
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

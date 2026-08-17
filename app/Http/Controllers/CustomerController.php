<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\Customer;

class CustomerController extends Controller
{
    public function index()
    {
        return view('pages.customer.index');
    }

    public function create(CustomerRequest $request)
    {
        dump($request);
    }

    public function update(Customer $customer, CustomerRequest $request)
    {

    }

    public function delete(Customer $customer)
    {

    }
}

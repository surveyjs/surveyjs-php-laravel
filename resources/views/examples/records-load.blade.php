@extends('layouts.example')

@section('description')
    <p>Show records from your database in a dynamic panel, one collapsed panel per record. A data source with a single <code>read</code> method loads every record in one request, and the panel pages, sorts and filters them in the browser. Without a key field and write methods, the records are read-only.</p>
@endsection

@section('try')
    <li>Open <strong>Requests</strong>: one <code>GET /api/orders</code> loaded all 240 orders.</li>
    <li>Go to the next page, sort by <strong>Amount</strong>, then filter by <strong>Country</strong> or search for a customer in <strong>Find orders</strong>. The list changes, but <strong>Requests</strong> shows no new request.</li>
    <li>Expand an order: its fields are read-only, and there is no button to add or delete an order.</li>
    <li>Open <strong>Data</strong> to see how many orders the database holds.</li>
@endsection

@section('actions')
    @include('examples.partials.records-status')
@endsection

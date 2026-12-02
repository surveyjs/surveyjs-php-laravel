@extends('layouts.example')

@section('description')
    <p>Let the database page, sort and filter the records when there are too many to load at once. The data source declares <code>capabilities</code>, and each page, sort or filter change sends one request. The filter travels as a JSON tree that the backend translates into a parameterized SQL query.</p>
@endsection

@section('try')
    <li>Open <strong>Requests</strong>: one <code>POST /api/orders/query</code> returned 10 records and the total number of orders.</li>
    <li>Go to the next page or sort by a column. Each change sends one request with new <code>skip</code> or <code>sort</code> values.</li>
    <li>Filter by <strong>Country</strong> or <strong>Status</strong>, then inspect the request body: <code>filter</code> holds the condition as a JSON tree, not as expression text.</li>
    <li>Search for <strong>O'Brien</strong> in <strong>Find orders</strong>. The quote reaches the database as a bound value, and the matching orders appear.</li>
@endsection

@section('actions')
    @include('examples.partials.records-status')
@endsection

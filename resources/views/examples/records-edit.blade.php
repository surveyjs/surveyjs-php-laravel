@extends('layouts.example')

@section('description')
    <p>Let users add, edit and delete records in a dynamic matrix. A key field and the <code>insert</code>, <code>update</code> and <code>remove</code> methods turn each change into one request, and an update sends only the fields that changed.</p>
@endsection

@section('try')
    <li>Edit a cell, add a row and delete a row. <strong>Requests</strong> shows one <code>PATCH</code>, <code>POST</code> or <code>DELETE</code> per action, and <strong>Data</strong> lists the changed, added and removed orders.</li>
    <li>Inspect the <code>PATCH</code> request body: it holds only the field you changed.</li>
    <li>Turn on <strong>Fail the next write</strong>, then edit a cell. The server rejects the change, the edit stays on screen, and the page says what failed.</li>
    <li>Press <strong>Start over</strong> to restore the original orders. Your changes are stored only in your own copy of the demo database.</li>
@endsection

@section('actions')
    {{-- Demo only: the next POST, PATCH or DELETE carries X-Demo-Fail, and the server answers 503 --}}
    <label class="flex items-center gap-2 text-gray-700"><input id="fail-next-write" type="checkbox">Fail the next write</label>
    @include('examples.partials.start-over')
    @include('examples.partials.records-status')
@endsection

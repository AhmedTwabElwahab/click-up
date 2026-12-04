@extends('layouts.app')

@section('title', $currentWorkspace['name'].' — ClickUp Core')

@section('shell_x_data')
listWorkspaceComponent({
    user: @js($user),
    currentWorkspace: @js($currentWorkspace),
    workspaces: @js($workspaces),
    initialSpaces: @js($initialSpaces),
    initialListId: @js($initialListId),
    unresolvedCommentsTotal: @js($unresolvedCommentsTotal)
})
@endsection

@section('content')
    @include('app.partials.views')
@endsection

@section('modals')
    @include('app.partials.task-modal')
    @include('app.partials.proofing-lightbox')
    @include('app.partials.hierarchy-modals')
    @include('app.partials.dependency-warning-modal')
@endsection

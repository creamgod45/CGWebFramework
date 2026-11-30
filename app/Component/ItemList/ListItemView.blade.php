@include('cg-component::ItemList.ListItemRow', ['item' => $component->resolve() + [
    'component' => $component,
    'key' => $component->key(),
]])

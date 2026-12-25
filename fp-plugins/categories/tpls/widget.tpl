{cache id='plugin_categories_widget' ttl=1800 group='widget-categories' vary=[$categories_showcount, $categories_definitions] vary_login=false}
{list_categories type=linked count=$categories_showcount definitions=$categories_definitions}
{/cache}

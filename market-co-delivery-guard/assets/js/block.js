(function (blocks, element, serverSideRender, i18n) {
    blocks.registerBlockType('marketco/delivery-selector', {
        title: i18n.__('Market & Co Delivery Location', 'market-co-delivery-guard'),
        category: 'widgets',
        icon: 'location-alt',
        description: i18n.__('Display the Market & Co delivery location selector.', 'market-co-delivery-guard'),
        edit: function () {
            return element.createElement(serverSideRender, {
                block: 'marketco/delivery-selector'
            });
        },
        save: function () {
            return null;
        }
    });
})(
    window.wp.blocks,
    window.wp.element,
    window.wp.serverSideRender,
    window.wp.i18n
);

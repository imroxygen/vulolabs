import { FC } from 'react';

// Local placeholder product image for the editor preview - no remote request.
const PLACEHOLDER_PRODUCT_IMAGE =
    'data:image/svg+xml;utf8,' +
    encodeURIComponent(
        '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300" viewBox="0 0 300 300"><rect width="300" height="300" fill="#f0f0f1"/><text x="150" y="155" font-family="sans-serif" font-size="20" fill="#787c82" text-anchor="middle">Product</text></svg>'
    );

const DummyExcludedProducts: FC = () => {
    const products = [1, 2, 3, 4];

    return (
        <ul className="products columns-4">
            {products.map((id) => (
                <li key={id} className="product type-product">
                    <a
                        href="#"
                        className="woocommerce-LoopProduct-link woocommerce-loop-product__link"
                        onClick={(e) => e.preventDefault()}
                    >
                        <img
                            src={PLACEHOLDER_PRODUCT_IMAGE}
                            alt="Excluded Product"
                            className="attachment-woocommerce_thumbnail size-woocommerce_thumbnail"
                        />

                        <h2 className="woocommerce-loop-product__title">
                            Excluded Product {id}
                        </h2>

                        <span className="price">
                            <bdi>$99.00</bdi>
                        </span>
                    </a>
                </li>
            ))}
        </ul>
    );
};

export default DummyExcludedProducts;
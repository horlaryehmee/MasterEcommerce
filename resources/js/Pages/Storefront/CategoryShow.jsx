import { router } from '@inertiajs/react';
import { useState } from 'react';
import CategoryHeader from '@/Components/Store/CategoryHeader';
import EmptyState from '@/Components/Store/EmptyState';
import GridLoading from '@/Components/Store/GridLoading';
import Pagination from '@/Components/Store/Pagination';
import { ProductGrid } from '@/Components/Store/ProductCard';
import SortSelect from '@/Components/Store/SortSelect';
import ResultCount, { cleanParams } from '@/Components/Store/ResultCount';
import StoreLayout from '@/Layouts/StoreLayout';

export default function CategoryShow({ category, products, filters, sorts }) {
    const [loading, setLoading] = useState(false);
    const sort = (value) =>
        router.get(category.url, cleanParams({ sort: value, search: filters.search }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });

    return (
        <StoreLayout>
            <CategoryHeader category={category} />

            <div className="container-page py-5 sm:py-10">
                <div className="flex items-center justify-between gap-4 border-b border-stone-100 pb-4 sm:pb-6">
                    <ResultCount products={products} />
                    {products.total > 0 && <SortSelect value={filters.sort} options={sorts} onChange={sort} />}
                </div>
                <div className="mt-6 sm:mt-8">
                    {products.data.length > 0 ? (
                        <GridLoading loading={loading}>
                            <ProductGrid products={products.data} eagerCount={4} />
                            <Pagination links={products.links} currentPage={products.current_page} lastPage={products.last_page} />
                        </GridLoading>
                    ) : (
                        <EmptyState
                            title="No products in this category yet"
                            message="We're stocking up. Browse our other products or ask us on WhatsApp about what you need."
                            clearHref="/products"
                            clearLabel="Browse all products"
                        />
                    )}
                </div>
            </div>
        </StoreLayout>
    );
}

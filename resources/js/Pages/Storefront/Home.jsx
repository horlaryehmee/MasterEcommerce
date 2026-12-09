import { PackageOpen } from 'lucide-react';
import { Fragment } from 'react';
import EmptyState from '@/Components/Store/EmptyState';
import AboutSection from '@/Components/Store/Home/AboutSection';
import FeaturedCategories from '@/Components/Store/Home/FeaturedCategories';
import Hero from '@/Components/Store/Home/Hero';
import HowItWorks from '@/Components/Store/Home/HowItWorks';
import Marquee from '@/Components/Store/Home/Marquee';
import ProductSection from '@/Components/Store/Home/ProductSection';
import PromoBanner from '@/Components/Store/Home/PromoBanner';
import ReviewsSection from '@/Components/Store/Home/ReviewsSection';
import WhyChooseUs from '@/Components/Store/Home/WhyChooseUs';
import usePhoneHidden from '@/hooks/usePhoneHidden';
import StoreLayout from '@/Layouts/StoreLayout';

const DEFAULT_ORDER = ['hero', 'marquee', 'categories', 'featured', 'promo', 'new_arrivals', 'why', 'reviews', 'about'];

/** Homepage sections, in the order the template (Admin → Templates) lays them out. */
export default function Home({ hero, marquee, categories, featured, newArrivals, promo, about, why, reviews, order }) {
    const hide = usePhoneHidden();
    const isEmpty = !hero && !marquee && !categories && !featured && !newArrivals && !promo && !about && !why;
    const sections = {
        hero: <Hero hero={hero} />,
        marquee: <Marquee marquee={marquee} />,
        categories: <FeaturedCategories section={categories} />,
        featured: <ProductSection section={featured} tinted />,
        promo: <PromoBanner promo={promo} />,
        new_arrivals: <ProductSection section={newArrivals} link="/products?sort=latest" />,
        why: <WhyChooseUs why={why} />,
        about: <AboutSection about={about} />,
        reviews: <ReviewsSection reviews={reviews} />,
        // Pixel (digital products): Choose → Pay → Download. Hidden in an empty shop.
        steps: isEmpty ? null : <HowItWorks />,
    };

    return (
        <StoreLayout>
            {(order?.length ? order : DEFAULT_ORDER).map((key) =>
                // Website Content → Phone view: sections switched off for phones stay on desktop and tablet.
                hide.has(key) && key !== 'hero' ? (
                    <div key={key} className="max-md:hidden">
                        {sections[key]}
                    </div>
                ) : (
                    <Fragment key={key}>{sections[key]}</Fragment>
                ),
            )}
            {isEmpty && (
                <div className="container-page py-20">
                    <EmptyState icon={PackageOpen} title="Our store is coming soon" message="We're adding our products right now. In the meantime, chat with us on WhatsApp — we're happy to help." />
                </div>
            )}
        </StoreLayout>
    );
}

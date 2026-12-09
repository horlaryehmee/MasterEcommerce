<?php

/*
 * Fashion & clothing demo: "Kora Atelier" on the Atelier template.
 * Loaded by NicheDemoSeeder (php artisan catalog:demo fashion).
 *
 * Product photos: demo-images/fashion/products/{slug}-1.webp, -2… (found
 * automatically). Other images are relative to demo-images/.
 * Reviews: [rating, name, title, body, hours ago, verified purchase].
 * Variations: 'options' => [name => values], colours as 'Label' => '#HEX';
 * 'variants' => ['add' => [value => extra price], 'out' => ['M / Sand'],
 * 'images' => [value => photo index]].
 */

return [
    'key' => 'fashion',
    'template' => 'atelier',
    'sku' => 'KA',

    'pages' => [
        'about' => [
            'title' => 'The Kora story',
            'image_path' => null,
            'content' => "## Rooted in Lagos. Worn your way.\n\nThere is a rhythm to getting dressed in Lagos. A print that starts a conversation. A crisp kaftan for a family celebration. An easy linen set that takes you from a slow morning to dinner with friends. Kora Atelier brings those moments into one wardrobe.\n\nOur edit moves between expressive African prints and quiet neutrals, relaxed shapes and considered tailoring. Choose a complete look or find the one piece that makes your favourite outfit feel new.\n\n## Make it yours\n\nExplore dresses, matching sets, shirts and kaftans, then finish with shoes, bags and jewellery. Need help choosing a size or putting a look together? Send us the product name on WhatsApp and we will talk through the details.\n\nFor pieces marked made to order, confirm your measurements and timing with us before placing your order.",
            'seo_title' => 'Our Story — Kora Atelier',
            'seo_description' => 'Meet Kora Atelier: a Lagos-inspired wardrobe of expressive prints, easy silhouettes and considered finishing touches.',
        ],
        'faq' => [
            'title' => 'A little help with your next look',
            'faq_items' => [
                ['question' => 'How do I choose my size?', 'answer' => 'Check the fit notes and available sizes on the product page. If you are between sizes, send us your bust or chest, waist and hip measurements on WhatsApp so we can help.'],
                ['question' => 'Can I order a custom size?', 'answer' => 'Selected pieces are available in custom measurements. Message us before ordering to confirm the fit, price and making time. Custom availability is listed in each product description.'],
                ['question' => 'How should I care for my clothes?', 'answer' => 'Follow the care instructions on the product page and garment label. Wash prints with similar colours, use a gentle detergent and dry away from direct sunlight. Handle satin and silk gently.'],
                ['question' => 'Will my print look exactly like the photo?', 'answer' => 'Print placement can vary from piece to piece. Hand-dyed adire also has natural variations, making each piece a little different.'],
                ['question' => 'Can you help me style an outfit?', 'answer' => 'Yes. Share the occasion, your preferred colours and the piece you have in mind on WhatsApp. We can suggest a complete look from the collection.'],
            ],
        ],
    ],

    'business' => [
        'business_name' => 'Kora Atelier',
        'business_description' => 'Modern African fashion for women and men: easy dresses, sharp tailoring, shoes and finishing touches, made to be worn and loved.',
        'email' => 'hello@koraatelier.example',
        'phone' => '+234 800 000 0000',
        'address' => '27 Bourdillon Road, Ikoyi, Lagos, Nigeria',
        'opening_hours' => "Monday – Saturday: 10:00am – 7:00pm\nSunday: 1:00pm – 5:00pm",
        'footer_description' => 'Ready-to-wear and made-to-order fashion from Lagos. Nationwide delivery, easy exchanges and styling help on WhatsApp.',
        'logo' => 'fashion/branding/logo.png',
        'favicon' => 'fashion/branding/favicon.png',
    ],

    'about_stats' => [
        ['value' => '8,500+', 'label' => 'Happy customers'],
        ['value' => '4.9 / 5', 'label' => 'Average rating'],
        ['value' => '7 days', 'label' => 'Easy exchanges'],
    ],

    'seo' => [
        'title' => 'Kora Atelier — Modern African Fashion for Women & Men',
        'description' => 'Shop dresses, two-piece sets, shirts, tailoring, shoes and bags at Kora Atelier. Ready-to-wear and made-to-order fashion with nationwide delivery.',
        'image' => 'fashion/banners/og-image.webp',
    ],

    'social' => [
        'instagram' => 'https://instagram.com/koraatelier.example',
        'tiktok' => 'https://tiktok.com/@koraatelier.example',
        'facebook' => 'https://facebook.com/koraatelier.example',
        'x' => 'https://x.com/koraatelier_example',
    ],

    'categories' => [
        'women' => ['name' => 'Women', 'description' => 'Dresses, sets, tops and skirts in bold prints and easy silhouettes.', 'image' => 'fashion/categories/women.webp'],
        'men' => ['name' => 'Men', 'description' => 'Shirts, kaftans, trousers and tailoring for work, weekends and owambe.', 'image' => 'fashion/categories/men.webp'],
        'shoes' => ['name' => 'Shoes', 'description' => 'Sneakers, heels, loafers and sandals to finish every look.', 'image' => 'fashion/categories/shoes.webp'],
        'bags' => ['name' => 'Bags', 'description' => 'Totes, clutches and crossbody bags in quality leather and woven fabrics.', 'image' => 'fashion/categories/bags.webp'],
        'accessories' => ['name' => 'Accessories', 'description' => 'Jewellery, sunglasses, belts and scarves: the details that make the outfit.', 'image' => 'fashion/categories/accessories.webp'],
    ],

    'products' => [
        'ada-ankara-maxi-dress' => [
            'category' => 'women', 'days' => 1, 'featured' => true, 'new' => true,
            'name' => 'Ada Ankara Maxi Dress', 'price' => 42000, 'compare' => 48000,
            'short' => 'A flowing maxi dress in bold Ankara print with puff sleeves, a cinched waist and side pockets.',
            'description' => "Made for weddings, birthdays and Sunday lunch, the Ada moves beautifully and photographs even better.\n\n## Details\n\n- 100% cotton wax print\n- Puff sleeves with elastic cuffs\n- Fitted bodice, invisible back zip\n- Full maxi skirt with side pockets\n- Hand wash or gentle machine wash\n\n## Fit\n\nTrue to size. Need it longer, shorter or in a custom size? Message us on WhatsApp before ordering.",
            'options' => ['Size' => ['8', '10', '12', '14', '16', '18'], 'Print' => ['Sunset' => '#E07A1F', 'Indigo' => '#2E3A87']],
            'variants' => ['add' => ['16' => 2000, '18' => 2000], 'out' => ['8 / Indigo'], 'images' => ['Indigo' => 1]],
            'reviews' => [
                [5, 'Chiamaka Udeh', 'Wore it to a wedding', 'I got compliments all night. The fabric is good quality and the pockets are a bonus!', 30, true],
                [5, 'Folake Adeyemi', 'Perfect fit', 'Followed the size guide and it fits like it was made for me. Delivery to Abuja took 3 days.', 52, true],
            ],
            'waiting' => [4, 'Ngozi Eze', 'Lovely dress', 'Beautiful print. The sleeves are a little tight on me but I still love it.', 5, false],
        ],
        'zara-two-piece-co-ord-set' => [
            'category' => 'women', 'days' => 3, 'featured' => true, 'new' => true,
            'name' => 'Zara Linen Two-Piece Set', 'price' => 36500,
            'short' => 'A relaxed linen shirt and wide-leg trouser set: smart enough for brunch, easy enough for travel.',
            'description' => "One set, three outfits: wear it together, or split the pieces with jeans and a slip dress.\n\n- Linen-cotton blend, light and breathable\n- Boxy short-sleeve shirt with buttons\n- High-rise wide-leg trousers with elastic back waist\n- Machine wash cold",
            'options' => ['Size' => ['S', 'M', 'L', 'XL'], 'Colour' => ['Sand' => '#D8C3A5', 'Sage' => '#9CAF88', 'Black' => '#111111']],
            'variants' => ['out' => ['XL / Sage'], 'images' => ['Sage' => 1]],
            'reviews' => [
                [5, 'Temi Ogunleye', 'My new favourite outfit', 'So comfortable and it does not crease as much as I feared. Bought the sand and now the black.', 70, true],
            ],
        ],
        'amara-satin-slip-dress' => [
            'category' => 'women', 'days' => 9, 'featured' => false, 'new' => false,
            'name' => 'Amara Satin Slip Dress', 'price' => 28000,
            'short' => 'A bias-cut satin midi dress with adjustable straps: dinner, date night or layered over a tee.',
            'description' => "A forever piece with a soft drape and a subtle sheen.\n\n- Satin with a soft drape\n- Adjustable spaghetti straps\n- Bias cut, midi length\n- Dry clean or cold hand wash",
            'options' => ['Size' => ['S', 'M', 'L'], 'Colour' => ['Champagne' => '#E8D3B0', 'Emerald' => '#0F6B4F', 'Black' => '#111111']],
            'reviews' => [
                [4, 'Bisi Lawal', 'Elegant', 'Looks expensive. Runs slightly small, so size up if you are between sizes.', 160, true],
            ],
        ],
        'kemi-pleated-midi-skirt' => [
            'category' => 'women', 'days' => 14, 'featured' => false, 'new' => false,
            'name' => 'Kemi Pleated Midi Skirt', 'price' => 19500,
            'short' => 'A swishy pleated midi skirt with an elastic waist that works with sneakers or heels.',
            'description' => "Our bestselling skirt, back in new colours.\n\n- Sunray pleats that hold their shape\n- Comfortable elastic waistband\n- Lined, midi length\n- Machine wash on a gentle cycle",
            'options' => ['Size' => ['S', 'M', 'L', 'XL'], 'Colour' => ['Mocha' => '#7B5A44', 'Olive' => '#6B7041']],
        ],
        'tunde-short-sleeve-kaftan' => [
            'category' => 'men', 'days' => 2, 'featured' => true, 'new' => true,
            'name' => 'Tunde Short-Sleeve Kaftan Set', 'price' => 45000, 'compare' => 52000,
            'short' => 'A clean, modern two-piece kaftan with subtle embroidery: owambe-ready without the fuss.',
            'description' => "Tailored in breathable cotton with neat embroidery at the neckline.\n\n- Short-sleeve top with side slits\n- Matching tapered trousers with drawstring\n- Cotton blend, soft and breathable\n- Made to order in 5–7 working days in custom sizes\n\nSend your measurements on WhatsApp for a custom fit.",
            'options' => ['Size' => ['M', 'L', 'XL', 'XXL'], 'Colour' => ['Ivory' => '#F2EBDD', 'Navy' => '#1F2A44', 'Wine' => '#6D1F2F']],
            'variants' => ['add' => ['XXL' => 3000], 'images' => ['Navy' => 1]],
            'reviews' => [
                [5, 'Ibrahim Sule', 'Very neat finishing', 'The embroidery is clean and it fits well. Wore it to my brother\'s wedding.', 40, true],
                [5, 'Kunle Adebayo', 'Quality', 'Fabric is soft and does not fade. Second one I have bought.', 90, true],
            ],
        ],
        'oxford-cotton-shirt' => [
            'category' => 'men', 'days' => 6, 'featured' => false, 'new' => true,
            'name' => 'Classic Oxford Cotton Shirt', 'price' => 18500,
            'short' => 'A crisp, slim-fit Oxford shirt for the office, dinner or under a blazer.',
            'description' => "The shirt every wardrobe needs.\n\n- 100% Oxford cotton\n- Slim fit, button-down collar\n- Curved hem: wear it tucked or untucked\n- Machine washable, easy to iron",
            'options' => ['Size' => ['S', 'M', 'L', 'XL', 'XXL'], 'Colour' => ['White' => '#FFFFFF', 'Sky Blue' => '#A9C6E8', 'Pink' => '#F1C6CF']],
            'reviews' => [
                [4, 'David Mensah', 'Good shirt', 'Nice thick cotton. Sleeves are slightly long for me, but overall great.', 120, false],
            ],
        ],
        'tailored-chino-trousers' => [
            'category' => 'men', 'days' => 18, 'featured' => false, 'new' => false,
            'name' => 'Tailored Stretch Chinos', 'price' => 22000,
            'short' => 'Slim, comfortable chinos with a little stretch: from Monday meetings to Friday drinks.',
            'description' => "- Cotton with 2% stretch\n- Slim tapered leg\n- Belt loops, side and back pockets\n- Waist sizes 30–38",
            'options' => ['Waist' => ['30', '32', '34', '36', '38'], 'Colour' => ['Khaki' => '#C3B091', 'Navy' => '#1F2A44', 'Black' => '#111111']],
            'variants' => ['out' => ['38 / Khaki']],
        ],
        'denim-trucker-jacket' => [
            'category' => 'men', 'days' => 25, 'featured' => false, 'new' => false, 'availability' => 'limited',
            'name' => 'Denim Trucker Jacket', 'price' => 34000,
            'short' => 'A classic mid-wash denim jacket that only gets better with wear.',
            'description' => "- 100% cotton denim\n- Button front, chest flap pockets\n- Regular fit\n- Unisex sizing",
        ],
        'aria-white-leather-sneakers' => [
            'category' => 'shoes', 'days' => 4, 'featured' => true, 'new' => true,
            'name' => 'Aria White Leather Sneakers', 'price' => 39500,
            'short' => 'Minimal white leather sneakers with a cushioned sole: the pair that goes with everything.',
            'description' => "- Genuine leather upper\n- Cushioned memory-foam insole\n- Durable rubber cup sole\n- Unisex, sizes 37–46\n\nWipe clean with a damp cloth.",
            'options' => ['Size' => ['37', '38', '39', '40', '41', '42', '43', '44', '45', '46']],
            'variants' => ['out' => ['37', '46']],
            'reviews' => [
                [5, 'Emeka Obi', 'Clean and comfy', 'Looks premium and I can walk in them all day. True to size.', 60, true],
                [5, 'Aisha Bello', 'Love them', 'Bought for my husband and ended up buying a pair for myself too.', 75, false],
            ],
        ],
        'naomi-block-heel-sandals' => [
            'category' => 'shoes', 'days' => 11, 'featured' => false, 'new' => false,
            'name' => 'Naomi Block-Heel Sandals', 'price' => 27500, 'compare' => 32000,
            'short' => 'Strappy sandals on a comfortable 7cm block heel: dance all night at the party.',
            'description' => "- Faux leather straps with buckle\n- 7cm block heel\n- Padded footbed\n- Sizes 36–42",
            'options' => ['Size' => ['36', '37', '38', '39', '40', '41', '42'], 'Colour' => ['Nude' => '#D9B99B', 'Black' => '#111111']],
        ],
        'suede-penny-loafers' => [
            'category' => 'shoes', 'days' => 20, 'featured' => false, 'new' => false,
            'name' => 'Suede Penny Loafers', 'price' => 46000,
            'short' => 'Handmade suede loafers that go from chinos to agbada in a step.',
            'description' => "Handmade by our shoemaker partners in Aba.\n\n- Soft suede upper, leather lining\n- Flexible stitched sole\n- Sizes 40–46",
            'options' => ['Size' => ['40', '41', '42', '43', '44', '45', '46'], 'Colour' => ['Tan' => '#A0703E', 'Brown' => '#5A3A22']],
            'reviews' => [
                [5, 'Segun Bakare', 'Made in Aba, made well', 'Excellent finishing and very comfortable. Proudly Nigerian.', 200, true],
            ],
        ],
        'lola-leather-tote-bag' => [
            'category' => 'bags', 'days' => 5, 'featured' => true, 'new' => true,
            'name' => 'Lola Leather Tote Bag', 'price' => 58000,
            'short' => 'A roomy, structured leather tote that fits a 14" laptop and everything else.',
            'description' => "- Genuine leather\n- Fits a 14\" laptop\n- Inner zip pocket and phone pocket\n- Magnetic closure\n- 38 × 30 × 14 cm",
            'options' => ['Colour' => ['Cognac' => '#9A5B2E', 'Black' => '#111111', 'Cream' => '#EFE6D2']],
            'variants' => ['add' => ['Cream' => 3000], 'out' => ['Cream'], 'images' => ['Black' => 1]],
            'reviews' => [
                [5, 'Ifeoma Nwosu', 'Worth it', 'The leather smells and feels amazing. My laptop, charger and makeup bag all fit.', 100, true],
            ],
        ],
        'woven-raffia-clutch' => [
            'category' => 'bags', 'days' => 16, 'featured' => false, 'new' => false,
            'name' => 'Woven Raffia Clutch', 'price' => 16500,
            'short' => 'A handwoven raffia clutch with a gold clasp for weddings, beaches and holidays.',
            'description' => "- Handwoven natural raffia\n- Gold-tone clasp, detachable chain strap\n- Fabric lining\n- 26 × 15 cm",
        ],
        'gold-layered-necklace-set' => [
            'category' => 'accessories', 'days' => 7, 'featured' => true, 'new' => false,
            'name' => 'Gold Layered Necklace Set', 'price' => 14500, 'compare' => 18000,
            'short' => 'Three dainty 18k gold-plated necklaces to wear together or on their own. Tarnish resistant.',
            'description' => "- 18k gold plating on stainless steel\n- Waterproof and tarnish resistant\n- Lengths: 40, 45 and 50 cm\n- Comes in a gift box",
            'reviews' => [
                [5, 'Zainab Lawal', 'Still shiny', 'I wear them in the shower and they still look new after two months.', 140, true],
            ],
        ],
        'cat-eye-sunglasses' => [
            'category' => 'accessories', 'days' => 22, 'featured' => false, 'new' => false,
            'name' => 'Retro Cat-Eye Sunglasses', 'price' => 12000,
            'short' => 'Statement cat-eye frames with UV400 lenses and a protective case.',
            'description' => "- UV400 protection\n- Lightweight acetate frame\n- Case and cleaning cloth included",
            'options' => ['Frame' => ['Black' => '#111111', 'Tortoise' => '#7A4B24']],
        ],
        'adire-silk-scarf' => [
            'category' => 'accessories', 'days' => 28, 'featured' => false, 'new' => false, 'availability' => 'on_request',
            'name' => 'Adire Silk Scarf', 'price' => 21000,
            'short' => 'A hand-dyed adire silk scarf, made in Abeokuta: wear it as a head wrap, neck scarf or on your bag.',
            'description' => "Every scarf is hand-dyed, so the pattern on yours will be unique.\n\n- 100% silk\n- 90 × 90 cm\n- Hand-dyed indigo adire\n\n*Made to order: please allow 7 days.*",
        ],
    ],

    'homepage' => [
        // Phones: the hero takes 60% of the screen height, so the categories peek in below it.
        'hero_mobile_vh' => 60,
        'announcement_enabled' => true,
        'announcement_text' => 'Free delivery in Lagos on orders over ₦50,000 · Easy 7-day exchanges',
        'announcement_link' => '/products',
        'announcement_bg_color' => '#111111',
        'announcement_text_color' => '#FFFFFF',

        'hero_enabled' => true,
        'hero_eyebrow' => 'The everyday occasion',
        'hero_heading' => 'Rooted in Lagos. Worn your way.',
        'hero_description' => 'Bold prints. Beautifully easy shapes. Discover dresses, relaxed sets and sharp tailoring for slow Sundays, big celebrations and everything between.',
        'hero_image_path' => 'fashion/banners/hero.webp',
        'hero_primary_text' => 'Shop the collection',
        'hero_primary_link' => '/products',
        'hero_secondary_text' => 'Chat on WhatsApp',
        'hero_secondary_link' => 'whatsapp',

        'marquee_enabled' => true,
        'marquee_items' => ['New drops every Friday', 'Made-to-order sizes', 'Free Lagos delivery over ₦50,000', 'Easy 7-day exchanges', 'Styling help on WhatsApp'],
        'marquee_separator' => '✦',
        'marquee_bg_color' => '#F3EFE8',
        'marquee_text_color' => '#111111',
        'marquee_border' => false,
        'marquee_uppercase' => true,
        'marquee_speed' => 'slow',

        'categories_enabled' => true,
        'categories_heading' => 'Shop the edit',
        'categories_subheading' => 'Pieces for her, for him and for the finishing touches.',

        'featured_enabled' => true,
        'featured_heading' => 'Bestsellers',
        'featured_subheading' => 'Start with a standout print, an effortless set or the perfect finishing touch.',

        'new_arrivals_enabled' => true,
        'new_arrivals_heading' => 'Just landed',
        'new_arrivals_subheading' => 'A fresh perspective on your everyday wardrobe.',
        'new_arrivals_count' => 8,

        'promo_enabled' => true,
        'promo_eyebrow' => 'Owambe season',
        'promo_badge' => 'Up to 20% off',
        'promo_bg_color' => '#E9DFD3',
        'promo_heading' => 'An invitation to stand out',
        'promo_description' => 'Maxi dresses, kaftans and statement heels for every wedding, birthday and celebration this season.',
        'promo_image_path' => 'fashion/banners/promo.webp',
        'promo_button_text' => 'Shop the edit',
        'promo_button_link' => '/categories/women',

        'about_enabled' => true,
        'about_heading' => 'Designed in Lagos, made to be worn',
        'about_body' => "Kora Atelier is a love letter to getting dressed in Lagos: the colour, the confidence and the occasions that turn an ordinary day into a memory. Our collection pairs expressive African prints with clean silhouettes and easy neutrals, so every piece feels like you.\n\nNot sure about your size? Send us a message on WhatsApp: we'll help you choose, or make it to your measurements.",
        'about_image_path' => 'fashion/banners/about.webp',

        'why_enabled' => true,
        'why_heading' => 'The Kora promise',
        'why_subheading' => 'Fashion that fits, from first message to delivery.',
        'why_items' => [
            ['icon' => 'badge-check', 'title' => 'Quality fabrics', 'text' => 'Cotton, linen and leather chosen to last.'],
            ['icon' => 'tag', 'title' => 'Custom sizes', 'text' => 'Most pieces can be made to your measurements.'],
            ['icon' => 'headset', 'title' => 'Easy exchanges', 'text' => 'Wrong size? Exchange it within 7 days.'],
            ['icon' => 'message-circle', 'title' => 'Styling help', 'text' => 'Ask us anything on WhatsApp.'],
        ],
    ],

    'slides' => [
        [
            'desktop' => 'fashion/slides/women-desktop.webp', 'mobile' => 'fashion/slides/women-mobile.webp',
            'eyebrow' => 'New season', 'heading' => 'Bold prints, easy shapes',
            'description' => 'Maxi dresses, co-ord sets and skirts made for sunshine.',
            'button_text' => 'Shop women', 'button_link' => '/categories/women',
            'secondary_text' => 'Chat on WhatsApp', 'secondary_link' => 'whatsapp',
            'text_theme' => 'dark', 'text_position' => 'left',
        ],
        [
            'desktop' => 'fashion/slides/men-desktop.webp', 'mobile' => 'fashion/slides/men-mobile.webp',
            'eyebrow' => 'For him', 'heading' => 'Easy presence. Sharp details.',
            'description' => 'Kaftans, shirts and loafers, tailored to fit.',
            'button_text' => 'Shop men', 'button_link' => '/categories/men',
            'text_theme' => 'dark', 'text_position' => 'left',
        ],
        [
            'desktop' => 'fashion/slides/accessories-desktop.webp', 'mobile' => 'fashion/slides/accessories-mobile.webp',
            'eyebrow' => 'Finishing touches', 'heading' => 'The details make the look',
            'description' => 'Bags, jewellery and sunglasses to complete every outfit.',
            'button_text' => 'Shop accessories', 'button_link' => '/categories/accessories',
            'text_theme' => 'dark', 'text_position' => 'left',
        ],
    ],
];

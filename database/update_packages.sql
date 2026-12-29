-- Run this in phpMyAdmin -> caterflow -> SQL tab to update your 3 packages to realistic Swadista Caterers pricing
UPDATE packages
SET name = 'Classic Service',
    description = 'Ideal for housewarmings, kitty parties, and family get-togethers with wholesome home-style service.',
    price_per_guest = 199.00,
    features = 'Welcome Drink|2 Veg Mains|Steamed Rice & Dal/Sambar|Papad, Pickle & Salad|1 Traditional Sweet|Serving Staff',
    badge = 'Popular'
WHERE id = 1;

UPDATE packages
SET name = 'Festive Feast',
    description = 'Our most booked package for birthdays, engagements, and corporate events with rich variety.',
    price_per_guest = 349.00,
    features = 'Welcome Mocktail|2 Starters|3 Main Course Dishes|Biryani / Pulao & Indian Breads|2 Desserts|Uniformed Buffet Crew',
    badge = 'Best Value'
WHERE id = 2;

UPDATE packages
SET name = 'Royal Banquet',
    description = 'Grand wedding & reception spread with live counters, chef supervision, and premium presentation.',
    price_per_guest = 499.00,
    features = 'Premium Welcome Bar|3 Starters|4 Main Course Dishes|Dum Biryani & Assorted Breads|2 Desserts|1 Live Counter|Dedicated Captain & Head Chef',
    badge = 'Signature'
WHERE id = 3;

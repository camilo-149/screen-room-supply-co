/* Camilo Arias 
   Home Theater Website Database
   Software Engineering - 198:490:Q2
*/
/* ---------- Drop tables: children first, parents last ---------- */
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS product_images;
DROP TABLE IF EXISTS product_options;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;

/* ---------- Create tables: parents first ---------- */

/* TABLE for Categories */
CREATE TABLE categories (
	category_id		INTEGER			GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
	name			VARCHAR(50)		NOT NULL UNIQUE,
	slug			VARCHAR(50)		NOT NULL UNIQUE
);

/* TABLE for Products */
CREATE TABLE products (
	product_id		INTEGER			GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
	category_id		INTEGER			NOT NULL,
	name			VARCHAR(150)	NOT NULL,
	description		TEXT			NULL,
	price			NUMERIC(10,2)	NOT NULL CHECK (price >= 0),
	stock			INTEGER			NOT NULL DEFAULT 0 CHECK (stock >= 0),
	tier			VARCHAR(10)		NOT NULL CHECK (tier IN ('BUDGET', 'MID', 'PREMIUM')),
	brand			VARCHAR(50)		NULL,
	image			VARCHAR(255)	NULL,
	layout_image	VARCHAR(255)	NULL,
	FOREIGN KEY (category_id) REFERENCES categories(category_id)
);

/* TABLE for Product Options */
CREATE TABLE product_options (
	option_id			INTEGER			GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
	product_id			INTEGER			NOT NULL,
	option_type			VARCHAR(30)		NOT NULL,
	label				VARCHAR(50)		NOT NULL,
	price_adjustment	NUMERIC(10,2)	NOT NULL DEFAULT 0 CHECK (price_adjustment >= 0),
	stock				INTEGER			NOT NULL DEFAULT 0 CHECK (stock >= 0),
	image				VARCHAR(255)	NULL,
	FOREIGN KEY (product_id) REFERENCES products(product_id),
	CONSTRAINT unique_product_option UNIQUE (product_id, label)
);

/* TABLE for Product Images (extra gallery photos) */
CREATE TABLE product_images (
	image_id		INTEGER			GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
	product_id		INTEGER			NOT NULL,
	file_name		VARCHAR(255)	NOT NULL,
	sort_order		INTEGER			NOT NULL DEFAULT 0,
	FOREIGN KEY (product_id) REFERENCES products(product_id)
);

/* TABLE for Orders */
CREATE TABLE orders (
	order_id			SERIAL PRIMARY KEY,
	order_number		VARCHAR(32) UNIQUE NOT NULL,
	customer_name		VARCHAR(150) NOT NULL,
	customer_email		VARCHAR(150) NOT NULL,
	shipping_address	TEXT NOT NULL,
	subtotal			NUMERIC(10, 2) NOT NULL,
	tax_amount			NUMERIC(10, 2) NOT NULL,
	grand_total			NUMERIC(10, 2) NOT NULL,
	created_at			TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

/* TABLE for Order Items */
CREATE TABLE order_items (
	order_item_id	SERIAL PRIMARY KEY,
	order_id		INT NOT NULL REFERENCES orders(order_id) ON DELETE CASCADE,
	product_id		INT NOT NULL REFERENCES products(product_id),
	option_id		INT NULL REFERENCES product_options(option_id),
	product_name	VARCHAR(200) NOT NULL,
	option_label	VARCHAR(150) NOT NULL DEFAULT '',
	unit_price		NUMERIC(10, 2) NOT NULL,
	quantity		INT NOT NULL CHECK (quantity > 0),
	line_total		NUMERIC(10, 2) NOT NULL
);
CREATE INDEX idx_orders_order_number ON orders(order_number);
CREATE INDEX idx_order_items_order_id ON order_items(order_id);

/* ---------- Insert data ---------- */

/* Categories */
INSERT INTO categories (name, slug) VALUES
('Audio/Speakers', 'audio'),
('Projectors & Screens', 'projectors-screens'),
('Seating/Furniture', 'seating'),
('Concession Machines', 'concession');

/* Products: Audio (category 1) */
INSERT INTO products (category_id, name, description, price, stock, tier, brand, image, layout_image)
VALUES
(	/* 1.) VALENCE SH-9000D Soundbar */
	1,
	'VALENCE SH-9000D 3.1.2ch Dolby Atmos Soundbar',
	'Bring the whole room to life with one sleek bar. This 3.1.2-channel Dolby Atmos soundbar has dedicated left, center, and right channels for clear dialogue, plus two up-firing height drivers that send effects overhead for 3D sound that surrounds you. A built-in subwoofer adds deep bass with a 40 Hz to 20 kHz frequency response, and HDMI eARC with 4K HDR pass-through connects it to your TV with a single cable.',
	299.99,
	10,
	'BUDGET',
	'VALENCE Electronics',
	'valence-sh-9000d-soundbar.png',
	NULL
),
(	/* 2.) KEO Technology 7000SZ Bipole Surround Speakers */
	1,
	'KEO Technology 7000SZ Bipole Surround Speakers (Pair)',
	'Make every scene surround you. These bipolar surround speakers fire sound from two angled faces, each with a 1-inch dome tweeter and 5-inch woofer, spreading effects and ambience across the whole room instead of from one spot. The 8-ohm passive design works with most AV receivers, with 60 Hz to 20 kHz response, and the compact cabinets mount on a wall or stand. Add a pair to your front speakers and step inside the movie.',
	399.99,
	3,
	'BUDGET',
	'KEO Technology',
	'keo-7000sz-surround-pair.png',
	NULL
),
(	/* 3.) VALENCE QLQ-1900 Subwoofer */
	1,
	'VALENCE QLQ-1900 Subwoofer 400W',
	'Feel the movie, not just hear it. This powerful subwoofer packs dual 12-inch woofers and a 400W RMS amplifier (800W peak) in one large cabinet, moving more air for deep, tight bass that gives explosions, engines, and soundtracks real impact. With 20 Hz to 200 Hz response, an adjustable crossover, phase control, and a line-level LFE input, it blends smoothly with your speakers and connects to most AV receivers.',
	399.99,
	8,
	'BUDGET',
	'VALENCE Electronics',
	'valence-qlq-1900-subwoofer.png',
	NULL
),
(	/* 4.) XUDIO Inc. 9300z 5.1.4 Speaker System */
	1,
	'XUDIO Inc. 9300z 5.1.4ch Speaker System',
	'This complete 5.1.4-channel system includes a dual-woofer center speaker for crisp dialogue, four bookshelf speakers for the front and surround channels, four angled height speakers for overhead effects, and a 12-inch 400W powered subwoofer. Rain, flyovers, and deep bass fill the room from every direction, with 28 Hz to 20 kHz system response. The 8-ohm passive speakers pair with an AV receiver, and the whole layout comes in one box. Please refer to the layout diagram for speaker placement.',
	2299.00,
	10,
	'MID',
	'XUDIO Inc.',
	'xudio-9300z-speaker-system.png',
	'xudio-9300z-setup-diagram.png'
),
(	/* 5.) XUDIO Inc. X7-1000 7.1.4 Speaker System */
	1,
	'XUDIO Inc. X7-1000 7.1.4ch Speaker System',
	'Fill the whole room with sound. This complete 7.1.4-channel system includes a dual-woofer center speaker, six bookshelf speakers for the front, side, and rear channels, four angled height speakers for overhead effects, and a 12-inch 400W powered subwoofer. Dialogue stays clear, effects move around and above you, and bass runs deep, with 28 Hz to 20 kHz system response. The 8-ohm passive speakers pair with an AV receiver. Please refer to the layout diagram for speaker placement.',
	3500.00,
	3,
	'PREMIUM',
	'XUDIO Inc.',
	'xudio-x7-1000-speaker-system.png',
	'xudio-x7-1000-setup-diagram.png'
),
(	/* 6.) PXP 9.1.4 Platinum Immersive Theater Sound System */
	1,
	'PXP 9.1.4ch Platinum Immersive Theater Sound System',
	'The ULTIMATE home cinema, built from studio-grade parts. This 9.1.4-channel immersive system pairs three powered front monitors, each with dual 6-inch woofers, a 2-inch midrange, and a 1-inch tweeter at 400W per driver, with six powered side and surround monitors, and four 2-way passive reference monitors for overhead effects, driven by a rack-mounted multichannel amplifier. Two active subwoofers with dual 8-inch woofers and transmission-line cabinets deliver deep, controlled bass. Every detail of a soundtrack stays clear at any volume, and effects move seamlessly around and above you. Please refer to the layout diagram for speaker placement.',
	9999.00,
	1,
	'PREMIUM',
	'PXP Audio Technology',
	'pxp-platinum-immersive-theater-sound-system.png',
	'pxp-platinum-immersive-theater-system-setup-diagram.png'
);

/* Products: Projectors & Screens (category 2). Stock lives in product_options. */
INSERT INTO products (category_id, name, description, price, stock, tier, brand, image, layout_image)
VALUES
(	/* 7.) LumenCore STV-2400 4K Projector WITH SCREEN */
	2,
	'LumenCore STV-2400 4K Projector WITH SCREEN',
	'This 4K UHD projector (3840 x 2160) delivers 2,400 ANSI lumens of brightness with HDR10 support, so it holds up in a dimly lit room and keeps colors rich. A laser light source rated for 20,000 hours, built-in keystone correction, and HDMI input make setup simple. Every package includes a fixed-frame screen. Select your screen size accordingly when ordering.',
	1999.99,
	0,
	'MID',
	'LumenCore Technology',
	'lumencore-stv-2400-4k-projector.png',
	NULL
),
(	/* 8.) LumenCore BV-1080 2K Projector WITH SCREEN */
	2,
	'LumenCore BV-1080 2K Full HD Projector WITH SCREEN',
	'Start your home theater with sharp Full HD picture. This 2K projector (1920 x 1080) delivers 1,600 ANSI lumens of brightness from an LED light source rated for 30,000 hours, with built-in keystone correction, HDMI and USB inputs. Every package includes a fixed-frame screen. Select your screen size accordingly when ordering.',
	449.00,
	0,
	'BUDGET',
	'LumenCore Technology',
	'lumencore-bv-1080-2k-projector.png',
	NULL
),
(	/* 9.) LumenCore IMAX Dual-Laser Cinema Projector WITH GIANT SCREEN */
	2,
	'LumenCore IMAX Dual-Laser Cinema Projector WITH GIANT SCREEN',
	'Bring a true giant-screen cinema home. This state-of-the-art reference projector pairs two laser light engines behind twin lenses for an image that stays extremely bright, sharp, and vivid, with over 30,000 ANSI lumens and native 4K resolution. A rugged, cooled cabinet on a wheeled base keeps it stable and easy to position. Every package includes a giant fixed-frame screen. Select your screen size accordingly when ordering.',
	30000.00,
	0,
	'PREMIUM',
	'LumenCore Technology',
	'lumencore-imax-dual-laser-cinema-projector.png',
	NULL
);

/* Products: Seating (category 3). Stock lives in product_options. */
INSERT INTO products (category_id, name, description, price, stock, tier, brand, image, layout_image)
VALUES
(	/* 10.) MovieSits Standard 4-Seat Theater Row */
	3,
	'MovieSits Standard 4-Seat Theater Row',
	'Turn your screening room into a true VIP cinema with a connected row of four stationary theater seats. Upholstered in smooth black faux leather with high-density foam cushioning and plush pillow-top headrests, the row is finished with shared armrests that include built-in cup holders, and blue LED base lighting to guide the way in dark rooms. Classic theater styling and effortless comfort make every movie feel like an event.',
	899.99,
	0,
	'MID',
	'MovieSits',
	'moviesits-standard-single-seat.png',
	NULL
),
(	/* 11.) MovieSits Recliner 4-Seat Theater Row */
	3,
	'MovieSits Recliner 4-Seat Theater Row',
	'Turn your screening room into a true VIP cinema with a connected row of four theater seats that recline. Upholstered in smooth black faux leather with diamond-stitched backs, high-density foam cushioning, and plush pillow-top headrests, each seat extends into a full recline with a footrest for stretched-out comfort. The row is finished with shared armrests that include built-in cup holders. Classic theater styling and effortless comfort make every movie feel like an event.',
	1399.99,
	0,
	'MID',
	'MovieSits',
	'moviesits-recliner-single-seat.png',
	NULL
),
(	/* 12.) MovieSits Premium 4-Seat Heated Recliner WITH Tray Tables */
	3,
	'MovieSits Premium 4-Seat Heated Recliner WITH Tray Tables',
	'Make movie night a full dining experience. This connected row of four recliners is upholstered in rich navy leather with diamond-stitched seats and backs, plush padded headrests, and a full recline with a footrest for stretched-out comfort. Built-in seat heating keeps every seat warm on cold nights, and each seat comes with its own detachable tray table for snacks, drinks, or a laptop, plus built-in cup holders. Blue LED base lighting adds a cinema glow in a dark room. Luxury comfort and everything within reach make every showing feel like a premiere.',
	2000.00,
	0,
	'MID',
	'MovieSits',
	'moviesits-premium-recliners-single.png',
	NULL
),
(	/* 13.) CineMotion 4D Haptic Motion Sensor Seating */
	3,
	'CineMotion 4D Haptic Motion Sensor Seating',
	'Feel every explosion, engine roar, and impact right in your seat. Engineered with built-in multi-axis motion actuators and tactile bass transducers, this 4D haptic theater recliner pitches, tilts, and vibrates in sync with your movies and games. Wrapped in charcoal-gray top-grain leather with wide architectural armrests, a motorized headrest, seat heating, recessed cup holders, and blue LED base lighting, it brings commercial 4D cinema motion into your private screening room. Choose a single seat, a connected double, or a full row of four.',
	3500.00,
	0,
	'PREMIUM',
	'CineMotion',
	'cinemotion-4d-haptic-motion-sensor-chair.png',
	NULL
);

/* Products: Concession Machines (category 4) */
INSERT INTO products (category_id, name, description, price, stock, tier, brand, image, layout_image)
VALUES
(	/* 14.) Retro Snacks Tabletop Popcorn Machine */
	4,
	'Tabletop Popcorn Machine',
	'Bring the movie theater snack bar to your countertop. This compact tabletop popcorn machine pops fresh batches in a 4-ounce stainless steel kettle, and the tempered glass cabinet lets everyone watch the kernels pop. A built-in warming light keeps the popcorn warm, and the removable tray makes cleanup quick. The retro red finish gives any theater room a classic snack-bar look.',
	499.99,
	12,
	'BUDGET',
	'Retro Snacks Co.',
	'retro-snacks-tabletop-popcorn-machine.png',
	NULL
),
(	/* 15.) Retro Snacks Vintage Popcorn Cart */
	4,
	'Vintage Popcorn Cart',
	'Roll a classic snack stand into your theater room. This vintage popcorn cart pairs a stainless steel kettle with a glass-paneled cabinet, so guests can watch each fresh batch pop and grab it hot from the display. The black roof with an ornate scroll topper, red body with gold trim, and "Fresh Hot Popcorn" front panel give it an old-time carnival look, and the large spoked wheels and side shelf let you roll it wherever movie night happens.',
	699.99,
	6,
	'MID',
	'Retro Snacks Co.',
	'retro-snacks-vintage-popcorn-cart.png',
	NULL
),
(	/* 16.) Golden Appliances Butter Dispenser */
	4,
	'Butter Topping Dispenser',
	'Serve golden popcorn topping the way a theater does. This stainless steel countertop dispenser has a push-button spout that delivers topping with one press, and the pull-out drip tray keeps the counter clean between servings. The rugged all-metal cabinet is built for movie nights, birthday parties, and busy snack bars, and the bold "Golden Delicious Topping" panel on the front gives your concession corner a true theater look. Pair it with a popcorn machine for a complete snack station.',
	399.99,
	5,
	'BUDGET',
	'Golden Appliances',
	'golden-butter-dispenser.jpg',
	NULL
),
(	/* 17.) Retro Snacks Cotton Candy Machine with Cart */
	4,
	'Cotton Candy Machine with Cart',
	'Spin up carnival fun at home. This cotton candy machine makes fluffy, melt-in-your-mouth cotton candy in a wide stainless steel bowl, and the clear dome keeps the sugar strands contained while everyone watches the cloud grow. Two switches control the heat and motor, and the side shelves hold cones, scoops, and sugar so everything stays within reach. The bright pink cabinet and spoked wheels give it a classic fairground look, and the cart rolls wherever the party is. Perfect for movie nights, birthdays, and family gatherings.',
	699.99,
	8,
	'MID',
	'Retro Snacks Co.',
	'retro-snacks-cotton-candy-machine.png',
	NULL
),
(	/* 18.) Retro Snacks Lighted Candy Display Case */
	4,
	'Lighted Candy Display Case',
	'Give your theater its own candy counter. This wall-mounted display case has a brass-toned frame, a glowing red "CANDY" sign topped with a row of round marquee lights, and three glass shelves that are lit from behind so every box stands out. Stock it with your favorite movie-night candy and guests can see everything at a glance before the show. The bold lighted sign and gold finish give any theater room a true lobby look, and the glass front keeps treats on display and within reach.',
	899.99,
	6,
	'MID',
	'Retro Snacks Co.',
	'retro-snacks-lighted-display-case.png',
	NULL
),
(	/* 19.) HydroSips Touchscreen Beverage Dispenser */
	4,
	'Touchscreen Beverage Dispenser',
	'Put a full soda fountain in your theater room. This countertop beverage dispenser has a large touchscreen where guests browse and pick their drinks, then pour from the dual nozzles into any cup. A stainless drip tray with a grate keeps spills off the counter, and the side cabinet holds the supplies that keep drinks cold and ready. The bold red and silver finish gives your snack bar a polished, commercial look, so movie night comes with unlimited refills.',
	8999.99,
	4,
	'PREMIUM',
	'HydroSips Co.',
	'hydrosips-touchscreen-beverage-dispenser.png',
	NULL
),
(	/* 20.) HydroSips Triple-Flavor Frozen Slushie Machine */
	4,
	'ICEE Triple-Flavor Frozen Slushie Machine',
	'Bring the iconic frozen drink stand to your theater room. This three-bowl machine keeps three flavors swirling and ready to pour, so guests can mix, match, or fill a cup with their favorite. A lit header panel makes the machine a bright focal point on your snack counter, and each bowl has its own dispensing handle for quick, easy refills. The bold red cabinet gives your concession area a lively, carnival look.',
	9999.99,
	2,
	'PREMIUM',
	'HydroSips Co.',
	'icee-triple-flavor-slushie-machine.png',
	NULL
);

/* Product options (product_id values match the insert order above) */
INSERT INTO product_options (product_id, option_type, label, price_adjustment, stock, image)
VALUES
/* 7.) LumenCore STV-2400 4K Projector */
(7, 'Screen size', '100-inch fixed-frame screen', 0,       5, '100in-projector-screen-size-diagram.png'),
(7, 'Screen size', '120-inch fixed-frame screen', 200.00,  3, '120in-projector-screen-size-diagram.png'),
(7, 'Screen size', '150-inch fixed-frame screen', 500.00,  2, '150in-projector-screen-size-diagram.png'),
/* 8.) LumenCore BV-1080 2K Projector */
(8, 'Screen size', '80-inch fixed-frame screen',  0,       8, '80in-projector-screen-size-diagram.png'),
(8, 'Screen size', '100-inch fixed-frame screen', 100.00,  6, '100in-projector-screen-size-diagram.png'),
(8, 'Screen size', '120-inch fixed-frame screen', 250.00,  4, '120in-projector-screen-size-diagram.png'),
/* 9.) LumenCore IMAX Dual-Laser Cinema Projector */
(9, 'Screen size', '200-inch giant fixed-frame screen', 0,         2, '200in-projector-screen-size-diagram.png'),
(9, 'Screen size', '250-inch giant fixed-frame screen', 6000.00,   2, '250in-projector-screen-size-diagram.png'),
(9, 'Screen size', '300-inch giant fixed-frame screen', 12000.00,  2, '300in-projector-screen-size-diagram.png'),
/* 10.) MovieSits Standard Theater Seating */
(10, 'Seating configuration', 'Single seat',      0,       10, 'moviesits-standard-single-seat.png'),
(10, 'Seating configuration', 'Double (2 seats)', 950.00,   8, 'moviesits-standard-double-seat.png'),
(10, 'Seating configuration', 'Row of 4 seats',   2400.00,  5, 'moviesits-standard-4seat-theater-row.png'),
/* 11.) MovieSits Recliner */
(11, 'Seating configuration', 'Single seat',      0,       10, 'moviesits-recliner-single-seat.png'),
(11, 'Seating configuration', 'Double (2 seats)', 950.00,   8, 'moviesits-recliner-double-seat.png'),
(11, 'Seating configuration', 'Row of 4 seats',   2400.00,  5, 'moviesits-recliner-4seat-theater-row.png'),
/* 12.) MovieSits Premium Heated Recliner WITH Tray Tables */
(12, 'Seating configuration', 'Single seat',      0,       10, 'moviesits-premium-recliners-single.png'),
(12, 'Seating configuration', 'Double (2 seats)', 950.00,   8, 'moviesits-premium-recliners-double.png'),
(12, 'Seating configuration', 'Row of 4 seats',   2400.00,  5, 'moviesits-premium-recliners-with-tables.png'),
/* 13.) CineMotion 4D Haptic Motion Sensor Seating */
(13, 'Seating configuration', 'Single seat',      0,        3, 'cinemotion-4d-haptic-motion-sensor-chair.png'),
(13, 'Seating configuration', 'Double (2 seats)', 3300.00,  2, 'cinemotion-4d-haptic-motion-sensor-double-seat.png'),
(13, 'Seating configuration', 'Row of 4 seats',   9700.00,  1, 'cinemotion-4d-haptic-motion-sensor-four-seats.png');

/* Extra gallery photos (the arrows on the product page) */
INSERT INTO product_images (product_id, file_name, sort_order)
VALUES
/* 13.) CineMotion 4D Haptic Motion Sensor Seating */
(13, 'cinemotion-4d-haptic-motion-sensor-controller.png', 1),
(13, 'cinemotion-4d-haptic-motion-sensor-recliner-controller.png', 2),
(13, 'premium-recliners-tables.png', 3),
/* 12.) MovieSits Premium 4-Seat Heated Recliner WITH Tray Tables */
(12, 'premium-recliners-tables.png', 1),
(12, 'moviesits-premium-recliners-controller.png', 2),
/* 11.) MovieSits Recliner 4-Seat Theater Row */
(11, 'moviesits-recliners-standard-controller.png', 1);

/* Safeguard: keep tiers in sync with price
   (budget under 500, mid 500 to 2,499.99, premium 2,500 and up) */
UPDATE products
SET tier = CASE
	WHEN price < 500  THEN 'BUDGET'
	WHEN price < 2500 THEN 'MID'
	ELSE 'PREMIUM'
END;

COMMIT;

/* ---------- Final check (pgAdmin shows only this last result) ----------
   Expected: categories 4, products 20, options 21, gallery_images 6, orders 0 */
SELECT (SELECT COUNT(*) FROM categories)      AS categories,
       (SELECT COUNT(*) FROM products)        AS products,
       (SELECT COUNT(*) FROM product_options) AS options,
       (SELECT COUNT(*) FROM product_images)  AS gallery_images,
       (SELECT COUNT(*) FROM orders)          AS orders;

/* Tier check:
SELECT c.name AS category,
       COUNT(*) FILTER (WHERE p.tier = 'BUDGET')  AS budget,
       COUNT(*) FILTER (WHERE p.tier = 'MID')     AS mid,
       COUNT(*) FILTER (WHERE p.tier = 'PREMIUM') AS premium
FROM categories c
LEFT JOIN products p ON p.category_id = c.category_id
GROUP BY c.name, c.category_id
ORDER BY c.category_id;
*/
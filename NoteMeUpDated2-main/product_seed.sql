
USE noteme;

INSERT INTO products
(product_code, name, description, price, category, image_path, is_available)
VALUES

-- 20 GENERAL DIGITAL PRODUCTS
('planner', 'Weekly Reset Planner', 'Organize your week with a simple and aesthetic planner.', 149.00, 'Digital Products', NULL, 1),
('study', 'Study Session Kit', 'Stay focused and organized during your study sessions.', 99.00, 'Digital Products', NULL, 1),
('creator', 'Creator Business Bundle', 'Helpful digital templates for content creators and small businesses.', 249.00, 'Digital Products', NULL, 1),
('journal', 'Everyday Digital Journal', 'A digital space for your thoughts, plans, and daily reflections.', 129.00, 'Digital Products', NULL, 1),
('budget', 'Monthly Budget Tracker', 'Track your monthly expenses, savings, and budget.', 119.00, 'Digital Products', NULL, 1),
('habit', 'Habit Tracker Bundle', 'Build consistent routines and track your daily habits.', 89.00, 'Digital Products', NULL, 1),
('notes', 'Aesthetic Digital Notes', 'Keep your notes neat, organized, and easy to review.', 99.00, 'Digital Products', NULL, 1),
('goals', 'Goal Setting Workbook', 'Plan your goals and break them into manageable steps.', 109.00, 'Digital Products', NULL, 1),
('meal', 'Meal Planner', 'Organize your meals and weekly food plans.', 89.00, 'Digital Products', NULL, 1),
('fitness', 'Wellness Journal', 'Keep track of your wellness routines and reflections.', 129.00, 'Digital Products', NULL, 1),
('content', 'Content Calendar', 'Plan and organize your social media content.', 149.00, 'Digital Products', NULL, 1),
('resume', 'Resume Template Kit', 'Create a clean and organized resume.', 99.00, 'Digital Products', NULL, 1),
('finance', 'Savings Challenge Kit', 'Make saving money more organized with simple trackers.', 79.00, 'Digital Products', NULL, 1),
('reading', 'Reading Journal', 'Track your reading progress, notes, and favorite books.', 89.00, 'Digital Products', NULL, 1),
('travel', 'Travel Planner', 'Organize your travel plans, itinerary, and expenses.', 119.00, 'Digital Products', NULL, 1),
('project', 'Project Management Kit', 'Manage tasks, deadlines, and project progress.', 179.00, 'Digital Products', NULL, 1),
('presentation', 'Presentation Template Kit', 'Create organized and visually pleasing presentations.', 159.00, 'Digital Products', NULL, 1),
('business', 'Small Business Starter Kit', 'Useful templates for organizing a small business.', 199.00, 'Digital Products', NULL, 1),
('daily', 'Daily Productivity Kit', 'Plan your daily tasks and keep track of priorities.', 139.00, 'Digital Products', NULL, 1),
('case-file', 'Case File', 'Digital notes and document templates designed to make organizing your schoolwork easier.', 149.00, 'Digital Products', NULL, 1),

-- 5 UNIVERSITY SERIES PRODUCTS
('canva-1', 'University Series 01', 'University Series · Campus template', 149.00, 'University Series', 'page-01.jpg', 1),
('canva-2', 'University Series 02', 'University Series · Campus template', 149.00, 'University Series', 'page-02.jpg', 1),
('canva-3', 'University Series 03', 'University Series · Campus template', 149.00, 'University Series', 'page-03.jpg', 1),
('canva-4', 'University Series 04', 'University Series · Campus template', 149.00, 'University Series', 'page-04.jpg', 1),
('canva-5', 'University Series 05', 'University Series · Campus template', 149.00, 'University Series', 'page-05.jpg', 1),

-- 5 COLOR COMBINATION PRODUCTS
('canva-6', 'Color Combination 01', 'Color Combinations · Palette variation', 179.00, 'Color Combinations', 'page-06.jpg', 1),
('canva-7', 'Color Combination 02', 'Color Combinations · Palette variation', 179.00, 'Color Combinations', 'page-07.jpg', 1),
('canva-8', 'Color Combination 03', 'Color Combinations · Palette variation', 179.00, 'Color Combinations', 'page-08.jpg', 1),
('canva-9', 'Color Combination 04', 'Color Combinations · Palette variation', 179.00, 'Color Combinations', 'page-09.jpg', 1),
('canva-10', 'Color Combination 05', 'Color Combinations · Palette variation', 179.00, 'Color Combinations', 'page-10.jpg', 1),

-- 5 GAME SERIES PRODUCTS
('canva-11', 'Game Series 01', 'Game Series · Spider-Man theme', 199.00, 'Game Series', 'page-11.jpg', 1),
('canva-12', 'Game Series 02', 'Game Series · Spider-Man theme', 199.00, 'Game Series', 'page-12.jpg', 1),
('canva-13', 'Game Series 03', 'Game Series · Spider-Man theme', 199.00, 'Game Series', 'page-13.jpg', 1),
('canva-14', 'Game Series 04', 'Game Series · Spider-Man theme', 199.00, 'Game Series', 'page-14.jpg', 1),
('canva-15', 'Game Series 05', 'Game Series · Spider-Man theme', 199.00, 'Game Series', 'page-15.jpg', 1),

-- 4 CUSTOMIZED TEMPLATE PRODUCTS
('canva-16', 'Customized Template 01', 'Customized Templates · Personalized design', 249.00, 'Customized Templates', 'page-16.jpg', 1),
('canva-17', 'Customized Template 02', 'Customized Templates · Personalized design', 249.00, 'Customized Templates', 'page-17.jpg', 1),
('canva-18', 'Customized Template 03', 'Customized Templates · Personalized design', 249.00, 'Customized Templates', 'page-18.jpg', 1),
('canva-19', 'Customized Template 04', 'Customized Templates · Personalized design', 249.00, 'Customized Templates', 'page-19.jpg', 1)

ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    description = VALUES(description),
    price = VALUES(price),
    category = VALUES(category),
    image_path = VALUES(image_path),
    is_available = VALUES(is_available);

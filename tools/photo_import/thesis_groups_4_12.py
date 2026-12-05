"""Transcription of the photographed theses in 4-12/Files/Book Collections/Thesis/PROGRAMS (batch 4).

One line per distinct thesis, read from the title page, the abstract page (Title / Researchers / Degree /
Year / Adviser), the copyright page or the hard cover, cross-checked against the saved OCR
(batch-4-12/ocr) and checked by eye on contact sheets where the OCR was weak (gold-on-maroon covers,
the REDMI business-plan photos, title pages with names in "Given Surname" order).

Columns (pipe separated):
  program   code in the `programs` table (BSBA-FM, BSED, BSENT, BSIT, BSPSYCH), from the degree line
  folders   R2 = BSBA-FM/Column 1 row 2, R3 = BSBA-FM/column 1 row 3, ED = BSED, IT = BSIT/Book,
            PS = BSPSYCH, EN = BSENT + BSIT (the BSIT folder holds the same BSENT business plans)
  type      capstone (title page says "Capstone Project") or thesis (everything else; research_type
            only has those two values)
  year      year on the title page (or abstract / cover when there is no title page)
  conf      high / medium (medium = something on the page is uncertain, see note)
  title, authors ("Surname, Given M." joined by "; "), adviser (report only, no column for it),
  call      call number on a spine sticker, as printed (only the bound BSIT capstones have them)
  note
"""

FOLDERS = {
    "R2": "Book Collections/Thesis/PROGRAMS/BSBA-FM/Column 1 row 2",
    "R3": "Book Collections/Thesis/PROGRAMS/BSBA-FM/column 1 row 3",
    "ED": "Book Collections/Thesis/PROGRAMS/BSED",
    "IT": "Book Collections/Thesis/PROGRAMS/BSIT/Book",
    "PS": "Book Collections/Thesis/PROGRAMS/BSPSYCH",
    "EN": "Book Collections/Thesis/PROGRAMS/BSENT",
}

PROGRAMS = {
    # code -> name, as they would go into `programs` (code is unique; the Add Book dropdown shows the name)
    "BSBA-FM": "Bachelor of Science in Business Administration major in Financial Management",
    "BSED": "Bachelor of Secondary Education",
    "BSENT": "Bachelor of Science in Entrepreneurship",
    "BSIT": "Bachelor of Science in Information Technology",
    "BSPSYCH": "Bachelor of Science in Psychology",
}

ROWS = """
BSBA-FM|R2|thesis|2026|high|Behavioral Factors Influencing the Adoption of Micro-Life Insurance Among Low-Income Earners in San Juan City|Calinao, Andrea Kate G.; Fabia, Jennifer S.; Fresco, Rex Jason R.; Gelano, Mechaela G.; Marco, Ma. Fhrancin M.|Ms. Kassandra Kay De Roxas||
BSBA-FM|R2|thesis|2026|high|The Influence of Affiliate Marketing Strategies on Consumer Behavior Among Students of the Polytechnic University of the Philippines - San Juan Campus|Faustino, John Rykiel B.; Mendoza, Angel F.; Pontipedra, Eunice Joie C.; Selebio, Jennifer C.; Tuscano, Joelle Madelleine B.|Mr. Jayson M. Noveda, MBA||
BSBA-FM|R2|thesis|2026|high|Factors Influencing Young Professionals' Switching Intention from Traditional Bank Loans to Online Lending Applications in Metro Manila Using the Push-Pull-Mooring (PPM) Model|Aguado, John Paul G.; Alibuyog, Maria Jeannaroth G.; Estabaya, Michael M.; Navalta, Angela Nicole P.; Palero, Isabella Nicole T.|||
BSBA-FM|R2|thesis|2026|high|Assessing Decent Work Conditions and Their Implications for the Financial Well-Being of Foodpanda Delivery Workers in San Juan City|Astillo, Shereelyn A.; Absalon, Angielyn B.; Goco, Sharmaine Bianca B.; Saraosos, Kristy Antonette A.; Vargas, Corine B.|||
BSBA-FM|R2|thesis|2026|high|World App in the Philippines: A Case Study on Consumer Perceptions and Regulatory Implications in Selected Cities in Metro Manila and Bulacan|Cadion, Elieza; Bagunas, Alyssa Czarmaine Llorine; De Castro, Cielo M.; Primavera, Gwyn Trisha S.|Asst. Prof. Peter Glenn J. Biason||
BSBA-FM|R2|thesis|2026|high|Factors Influencing Gambling Intention Among Students Engaging in Online Gambling at Polytechnic University of the Philippines - San Juan Campus|Cabral, Marivel Q.; Labro, Jhiana T.; Legaspi, Miacca Jade A.; Paras, Jude Patrick F.|Mr. Mark Anthony Zanoria Tadiosa, MBA||
BSBA-FM|R2|thesis|2026|medium|Lived Experiences on the Poppo Live App: The Case of Filipino Mothers in Metro Manila|Tajos, Khirstine; Cruz, Trisha Mae; Delos Santos, Jaymee; Pascual, Novita; Salon, Maria Rocel|Mr. Xyrus Anthony Cendana||no title page photographed; names from the abstract and cover (no middle initials printed)
BSBA-FM|R2,R3|thesis|2025|high|Crafting Change, Empowering Lives: A Feasibility Study of the Woodworks Wonders|Baniqued, Sunshine Bren P.; Domingo, Erica Faye D.; Fontanilla, Ritchelle Anne C.; Reyes, Gaile Johlan D.; Salvador, Karla Ann L.|Dr. Ezekiel U. Manuel||photographed in both BSBA-FM folders
BSBA-FM|R2|thesis|2025|high|The Feasibility Study of Coco Bloom: Coconut Fiber Bag|Alerta, Anne Cristel; Mauricio, Jan Emmanuel V.; Munda, Jaysabel D.; Teodosio, James Michael P.; Veloso, Wency L.|Dr. Ezekiel U. Manuel||
BSBA-FM|R2|thesis|2025|high|Combining Sustainability, Customization, and Pet Comfort: A Feasibility Study of Handmade Crochet Pet Accessories|Ferrer, Marize Dianne F.; Floriano, Ma. Antonette B.; Magno, Christian P.; Sanes, Hannah Jen B.; Sapiera, Clarissa Mae M.; Taguinod, Jerry Mea S.|Dr. Ezekiel U. Manuel||
BSBA-FM|R2|thesis|2025|medium|Reviving Cloth Scraps, One Thread at a Time: The Feasibility Study of Rag as Laptop Bag (Laptote Bag)|Demate, Kristhine S.; Evora, Michaela Laicah; Hermosa, Kemberly C.; Modino, Abbegail P.; Planteras, Adrian Edward E.|Dr. Ezekiel U. Manuel||no title page; abstract reads "Demate", cover OCR "Demage"
BSBA-FM|R2|thesis|2025|high|Assessing the Feasibility of Operating an In-Campus Hotel in Polytechnic University of the Philippines - San Juan City Campus|Allana, Ashleigh Chloe B.; Binadas, Antonette F.; Pangsayan, Hayanisa T.; Panti, Cheska Leigh D.; Vergara, Eumie P.|||
BSBA-FM|R2|thesis|2025|high|Factors Influencing Dining Choices: Analyzing Customers' Purchase Intentions at Organico Gourmet in San Juan City Using Push and Pull Factor Theory|Balingit, Jazmin Karylle S.; Cacacha, Marcus Christian C.; Conde, Kc L.; Jumalon, Adrian G.; Marilaso, Maribel C.|||
BSBA-FM|R2|thesis|2025|high|Understanding the Role of User-Generated Content in the Lens of Generation Z in the Cosmetics Industry on Social Media Platform|Dayon, Jessica D.; Fernandez, Nicole Emmanuelle L.; Orbillo, Deanne Erica C.; Uyaco, Baby Ether L.; Valenzuela, Hanna Faith|||
BSBA-FM|R3|thesis|2025|high|Assessing the Feasibility of Developing and Selling a Pili Oil-Infused Sunscreen at San Juan City|Aralar, Reyn Bianca C.; Ulid, Nadine Angela S.; Dimaangay, Alleah C.; Corpuz, Jenina Mae B.|||
BSBA-FM|R3|thesis|2025|high|A Descriptive Study of Customer Perception of Brand Image and Purchasing Decisions at Wing 88|Bayanay, Shaira Rose G.; Morta, Jewell Raine L.; Remedio, Annalyn O.; Santoral, Alleah Yra A.; Serwelas, Meg Jasmine V.; Villarosa, Kyla Camille T.|||
BSBA-FM|R3|thesis|2025|high|Exploring the Personal Financial Planning of Working Students Through Their Personal Story|Benjamin, Joshua Paul U.; Diega, Maria Esabel; Granito, Keena Florence P.; Lopina, Kris Marie A.; Loterina, Monica Kzen B.; Tabaosuarez, Erica|||
BSBA-FM|R3|thesis|2025|high|The Feasibility Study of Urban Threads: A Reversible Denim Hobo Bag|Caras, Julie Ann M.; Laxamana, Kristine M.; Salveron, Jalee Anne L.; Teves, Althea Marie S.; Tangi, Chenie Mae T.; Villamiel, Joenel S.|Dr. Ezekiel U. Manuel||
BSBA-FM|R3|thesis|2025|high|The Moderating Role of Gender in the Relationship Between Gender-Inclusive Marketing and Gen Z Purchasing Intentions for Cosmetic Products: The Case of PUP San Juan Campus Students|Apa, Jennifer Mae T.; Jardin, Joedi Mae M.; Manaois, Andrea M.; Soria, Maika Angeline E.; Timtim, Alaiza Marie M.|||
BSBA-FM|R3|thesis|2024|high|The Feasibility Study of Bambuclava: An Antibacterial Alternative to Disposable Shower Caps for Ride-Hailing Commuters|Bedaño, Kyla Thea C.; Cha, Kyung Cheol D.; Homerez, Cristine Joy C.; Lucas, Jasmin Joy A.; Maturan, Chesca Marie H.|Dr. Ezekiel U. Manuel||year from the abstract (title page has none)
BSBA-FM|R3|thesis|2025|high|The Feasibility Study of Purrfect Getaway: Your Pet's Perfect Staycation in Greenhills, San Juan City|Callada, Vallerie Mae R.; Clemente, Lester M.; Cruz, Jed Marvin J.; Delos Santos, Margaret Shaen A.; Esguerra, Melissa M.; Menor, Athena R.|Dr. Ezekiel U. Manuel||
BSBA-FM|R3|thesis|2025|medium|The Feasibility Study of a Business Product, an Oil Solidifier: SpillFix|Bongot, Christine Y.; Aljas, Michaela S.; Martinez, Vanisa Rei DV.; Manangan, John Louie M.; Laureto, Maryrose A.|Dr. Ezekiel U. Manuel||title worded differently on cover and abstract; author order differs (cover starts with Aljas)
BSBA-FM|R3|thesis|2025|high|Business with a Purpose: A Project Feasibility Study for Hattrix Headwear Business|Caro, Cyrene Mae D.; Apolinar, Antonette Joy L.; Miguel, Jessica Fate J.; Tatac, Jonel Vern C.; Villona, Angelu D.|||title page dated 2024-2025
BSBA-FM|R3|thesis|2023|high|Nayari: Handcrafted Crochet Tumbler Holders|Bonbon, Alexis Mary A.; Eder, Daniela; Elmido, Earl Spencer; Lua, Judy Ann T.; Reyes, Julia Ross A.; Velasco, Xyrelle Francine D.; Villas, Cristine Joyce T.|||title page dated 2022-2023
BSBA-FM|R3|thesis|2024|medium|The Feasibility Study of Coco Solutions: Coconut Fiber Pot|Furaque, Shekinah Mycah P.; Luga, Rea S.; Ramirez, Rhody Marie C.|Asst. Prof. Peter Glenn J. Biason||title page prints both "Ramirez, Rhody Marie C." and "Ramirez, Rhody Maris C."; kept one (approved default) - librarian to confirm
BSED|ED|thesis|2026|high|Inclusion of Filipino Muslim Literature in Developing an Audio-Visual Instructional Material for Grade 7 Students|Layco, Fel Angelo R.; Narvaez, Jelyn G.; Purganan, Abigail B.; Sesalim, Mary Gwyneth Nicole B.|Dr. Erwin C. Dela Cruz||no title page; from the abstract
BSED|ED|thesis|2026|high|Inclusivity on Gender, Religion, Culture, and Special Needs Education Among English Classrooms in San Juan National High School: A Basis for an Awareness Seminar for Students|Apostol, Hilary Ann S.; Gimenez, Patrick M.; Infante, Alexcel Eve M.; Ordan, Julius Renz M.|||
BSED|ED|thesis|2026|high|ThinkInk: Development and Evaluation of a Supplementary Learning Card Game for Grade 7 Students in San Juan City|Bernasor, Ederhyza R.; Garcia, Nicollete Pearl D.; Mendoza, John Symon C.; Miranday, Ken Rhazel G.|||
BSED|ED|thesis|2026|high|Evaluating the Perceptions of Stakeholders of PUP San Juan from the Bachelor of Secondary Education Major in English on Its Vision, Mission, Goals, and Objectives|Laurio, Liezel G.; Liao, Merry Joy S.; Mabaling, Lance Tristan F.; Sacdal, Gwen Valerie N.|||
BSED|ED|thesis|2025|high|Characterizing the Instructional Materials Used in PUP San Juan Campus During the Academic Year 2023-2024: Students' Perception from the Bachelor of Secondary Education Major in English|Balatbat, John Jayzel G.; Caalim, Jackie Lyn L.; Dela Soledad, Shaina Mae S.; Mondido, Kristine C.|Inst. Ian J. Saguindan||
BSED|ED|thesis|2025|high|Tertiary Education Pathways: A Study of Program Selection and Enrollment Alignment Among San Juan Senior High Academic and Tech-Voc Graduates Enrolled in PUP San Juan|Atabay, Edmart B.; Ocampo, Angela Lorilaine E.; Siy, Bryan Kristoffer B.|Dr. Erwin C. Dela Cruz||no title page; abstract + copyright page
BSED|ED|thesis|2025|high|Patinturo: An Educational Game for Objective Assessment|Batitay, Janelle L.; Ibra, Nor Sophia A.; Macalma, Bianca Isabelle D.; Naig, Mary Grace L.|||
BSED|ED|thesis|2025|high|Documenting Lubang's Feast of San Isidro Labrador: An Educational Magazine|Buenconsejo, Daniela Marie L.; Cajayon, Joanna Claire R.; Garcia, John Philip; Ibon, Angela Mariz A.|Dr. Ian I. Llenares, PhD||
BSED|ED|thesis|2025|high|Utilizing a Research-Based Classroom Reading Activity Booklet in Improving the Oral and Silent Reading Skills of Grade 7 Learners at Friendship Home Father Luis Amigó Inc.|Caaya, Kristine Hrolyn D.; De Guzman, Kyla Grace A.; Lachica, Anthonette C.; Santos, Aleck Jenny C.|Inst. Jane L. Mendoza||
BSED|ED|thesis|2026|high|Implementation of Pangasinan Literature-Based Supplementary Instructional Material in Selected Grade 7 Classes of Natividad National High School|Banaag, Maxene Sofia P.; Cabalonga, Jeverlyn L.; Rimando, Marian Hally T.|||
BSED|ED|thesis|2026|high|Project Kwento Padyak: A Feasibility Study in Crafting a Mini Mobile Library in the Community of Brgy. Sta. Lucia, Pasig City, Philippines|Alquisar, Jhon Carlos A.; Navea, Joanna Marie A.; Redublado, Rosebel C.; Timuat, Kim Ashley M.|||
BSED|ED|thesis|2026|high|LitArena: Development and Evaluation of a Literature-Themed Board Game for Grade 7 Students|Alabastro, Jello B.; Munez, Anthony; Tagulao, Rica Mae P.; Tomias, Hyacinth C.|||
BSED|ED|thesis|2025|medium|The Life of Hiroo Onoda Based on the Oral Narration of the Selected Local Elders from Lubang, Occidental Mindoro|Dela Cruz, Maria Milagros; Ferrer, Princess Joy P.; Magsipoc, Angela C.; Tulaylay, Rea Joy T.|||cover only (no title page); cover says 2025, copyright page 2026
BSED|ED|thesis|2023|high|A Survey of Teaching Strategies and Experiences of the Pre-Service Teachers of Polytechnic University of the Philippines - San Juan Branch|Altares, Roseann I.; Canada, Michelle Ann B.; Equipado, Grace C.; Unsang, Nheym Russyll R.|||Altares is on the title and copyright pages (OCR dropped her)
BSED|ED|thesis|2023|high|Challenges of Pre-Service Teachers and Their Interventions Using Technology During Teaching Internship|Cabañal, Richmon Glen D.; Rivera, Rica S.; Sierra, Aubrey Myls D.; Tan, John Roi B.; Valencia, Gelie Ann B.|||
BSED|ED|thesis|2023|high|Teaching and Assessing the Writing Skills of Grade 8 Students: Lived Experiences of Pre-Service Teachers|Del Rosario, Anna Francesca J.; Donarber, Samantha Emmanuel L.; Flores, Mary Katherine C.; Orpilla, William A., Jr.|Inst. Jane L. Mendoza||read from the cover (title page OCR unreadable)
BSED|ED|thesis|2023|medium|The Extent of Usage of Technology-Based Instructional Materials of the Pre-Service Teachers of PUP San Juan|Galang, Lizzeth Anne M.; Nabong, Irish F.; Rosauro, Neil Russell D.; Sison, Niha Mae B.|Inst. Jane L. Mendoza||no title page; authors from the copyright page (the abstract has no Researchers line)
BSED|ED|thesis|2024|high|Senior High School Students' Program Selection in Tertiary Education: A Basis for Academic Program Offerings|Ariola, Zamira L.; Guilalas, Renz F.; Sagalongos, Philip Ryan V.; Tabbu, Angelika G.|Inst. Mia Queenses T. Ocfemia||
BSED|ED|thesis|2024|medium|Reading Literacy of Grade 7 Students at San Juan National High School: A Basis for Instructional Material for Reading|Herrera, Cathlyn Ann; Diez, Sophia Marie; Merencillo, Lei Ann Camille; Olavidez, Ma. Elena; Lingat, Richardo|Inst. Ian Saguindan||no title page; names from the abstract (no middle initials printed)
BSED|ED|thesis|2025|high|Lived Experiences of Bachelor of Secondary Education Major in English Test Takers from PUP San Juan: Discussions on the Components of Specialization in the Licensure Examination for Professional Teachers September 2023 and March 2024|Belando, Edgar A., Jr.; Brolagda, Ella Mae A.; Germina, Bea Allondra S.; Zapata, Roan Lyn T.|Inst. Jane L. Mendoza||Belando is on the copyright page
BSED|ED|thesis|2025|high|Assessing the Reading Proficiency Level of Selected ALS Junior High School Learners of San Juan City School Year 2023-2024: Basis for Self-Learning Materials for Reading|Dalumpines, Renalyn A.; Jabaybay, Derico D.; Mista, Kimberly Anne G.|||
BSED|ED|thesis|2025|high|Between Pages Juanventures: A Game-Based Approach in Teaching the Epic 'Beowulf'|Laconico, Ivan Mark L.; Llorera, Edielen N.; Pasco, Meriam F.|Inst. Jane L. Mendoza||
BSED|ED|thesis|2024|high|The Strategies and Challenges of Education on Wheels: A Basis on a Proposed Mobile Education System in Polytechnic University of the Philippines - San Juan City Campus|Sierra, Audreylhynn D.; Yodico, Jeralene O.; Zapanta, Renalyn G.|Assoc. Prof. Raquel A. Arevalo||adviser from the copyright page
BSED|ED|thesis|2025|high|Culturally Responsive English Instruction (CRT): Teaching Practices at San Juan Public High Schools|Bargo, Carmela R.; De Los Reyes, Ma. Patricia D.|Inst. Jane L. Mendoza||no title page; abstract + copyright page
BSED|ED|thesis|2025|medium|Webcomics as an Instructional Material for Teaching Philippine Literature Among Grade 7 Students in Salapan Integrated School, San Juan City|Go, Dawn Ashley; Grafilo, Akisha Zamanta M.; Marco, Allyssa Mae B.; Ragot, Renz Andrei C.|Inst. Ian J. Saguindan, LPT||title page 2025, abstract and copyright page 2026
BSED|ED|thesis|2025|high|21st Century Skills Across Content, Pedagogy, and Assessment: Understanding Learning Experiences of Bachelor of Secondary Education Major in English Students of PUP - San Juan City Campus|Aguilar, Mheriel Ann A.; Barbac, Jaffaith S.; Narag, Sheena Marie U.; San Juan, Niño I.|Inst. Ian J. Saguindan||
BSIT|IT|capstone|2025|high|AppealEase: An Online E-Filing and Case Management System for the Court of Appeals|Florida, Cogie C.; Jocson, JV Ferdinand G.; Pastora, Rupert John P.; Rabano, Brian P.; Tarriela, Robert James O.|||
BSIT|IT|capstone|2025|high|A Tech-Forward Approach to GUFC Solane's Sales and Inventory System with Barcode and Serial Number Integration|Acob, Rommel D.; Capili, Mia Carryl V.; Masibay, El Cherry Mae D.; Nacario, Francis Andrei B.; Plarisan, Marc Nicholson M.|Elias A. Austria||
BSIT|IT|capstone|2026|high|IskoolToura PASIGology: An AR-Based Mobile Application Highlighting the Historical and Cultural Heritage of Pasig City|Alinton, John Daniel B.; Carable, Luisa R.; De Jesus, Edhiev Harold Ken O.; Iruguin, Angel Jasmin G.; Nogot, Josephine Claire G.|||
BSIT|IT|capstone|2025|high|D'Villager: A Subdivision Management System for Pamahay Village San Jose, Rodriguez, Rizal|Cortez, Jaspher Xyke M.; Fabellon, Rydel F.; Fuentes, Manuelito A.; Lapura, Danhill L.; Omandam, Rona Mae A.; Rebusquillo, John Rey K.|Elias A. Austria||
BSIT|IT|capstone|2026|high|Digitizing Tenant Billing and Communication: A Cloud-Based Solution for Residential Apartments|Agojo, Laira Anne D.; Apdal, Justine V.; Cañal, John Romel E.; Embuido, Rian Jake S.|||
BSIT|IT|capstone|2026|high|KLynX+: Modernizing Barangay Medical Records Through Intuitive Web and Mobile Platforms for Improved Data Management and Patient Care|Mabitado, Rie Berna; Prudente, Anthony D.; Sanchez, Coleen Faye Z.; Semera, Carl Louie A.|||Mabitado is on the title page and cover (OCR dropped her)
BSIT|IT|capstone|2023|high|Production Management System|Galvez, Ashley A.; Ignacio, Francis Joaquin V.; Lequigan, Greanne J.; Millamina, Charmane T.; Villareal, Angelica M.|||
BSIT|IT|capstone|2025|high|Health Me!: A Gamification Application for Physical Therapy|Cinco, Zaki Vishnu A.; Ladisla, Jan Vince Anthony M.; Pascual, Fhilip Emmanuel Q.; Serrano, Karl Andrei M.; Yambao, Jessie Jeff S.|||
BSIT|IT|capstone|2025|high|DAZSMA-SAMS: School Assets Management System|Cajayon, Liana Melicent V.; Mañibo, Vencent Roleo G.; Policarpio, Archangel N.; Rosales, Joseph Anthony S.; Vitaliz, Daniel Paulo H.||2425 BSIT (SJ) C5|
BSIT|IT|capstone|2025|high|ClicknHire: A Web-Based E-Recruitment Platform for Bayloni Manpower Services|Chavez, Albrecht Carl P.; Daday, Trisha Mae B.; Iyog, Jicel Ann V.; Manuel, Rena Mae M.; Nakpil, Camille Kerstien E.||2425 BSIT (SJ) C3|
BSIT|IT|capstone|2025|high|e-Tapon Mo, Kita Ko: A Waste Segregation System|Bautista, Ezra Kate C.; Datu, Daniel John A.; Junatas, John Raymond T.; Mapanao, Alyssa Marie C.; Osorio, Jiosanna Love||2425 BSIT (SJ) B2|
BSIT|IT|capstone|2025|high|RequEase: An Interactive Request Assistance for Barangay Addition Hills|Alingayao, Sherwin D.; Gutierrez, Aron John R.; Jordan, Rica Paula H.; Obenieta, John Dave C.; Villanueva, John Oliver||2425 BSIT (SJ) A7|
BSIT|IT|capstone|2025|high|ALPAS: Telemental Health System|Acabo, Adrian C.; Espocia, Christine Mae B.; Gatan, Aleah May; Jardin, Jenalyn A.; Malubag, Clarence Jan G.; Ureta, Kisses H.||2425 BSIT (SJ) A4|
BSIT|IT|capstone|2025|high|JuanTapp: A Mobile Application for Emergency Responses|Ayonan, Hassan E.; Crimen, Lance Lemuel A.; Domingo, Margarita R.; Gutierrez, Kim Ashley H.; Nueva, Rock Lawrence A.|Elias A. Austria|2425 BSIT (SJ) A1|no title page; abstract + copyright page + spine
BSIT|IT|capstone|2024|high|2-in-1 Inventory and Sales Management System for Recare|Aguilar, Kim; Pertez, Joey P.; Quipquipan, Emmanuel L.; Rosales, Shane Kirsten S.|Asst. Prof. Elias A. Austria|2324 BSIT (SJ) R9|
BSIT|IT|capstone|2024|high|An Online Web-Based Point of Sales and Inventory Management of Wisehunt Trading Company|Lombao, Joaquin Enrique A.; Maglaya, Ralph Matthew C.; Mendoza, Jelissa C.; Ohoy, Christian G.||2324 BSIT (SJ) M12|cover + spine only
BSIT|IT|capstone|2024|high|MÑZ MotoHub: A Web-Based Sales and Inventory Management System|Bagtas, Levi B.; Fuerte, Joyce D.; Muñoz, Powell Rei C.; Santos, Dylan Gabriel A.|Mr. Elias A. Austria|2324 BSIT (SJ) M10|
BSIT|IT|capstone|2024|high|Home Dreamers: A Real Estate Web-Based System for Home Dreamers Reality and Development Corporation|Cave, Chester S.; Fordan, Christine J.; Pantig, Ryan Jay|||
BSIT|IT|capstone|2024|high|SnapGuide: An Itinerary and Transportation-Focused Travel Guide Application|Calderon, Jewel Ashley G.; Fernando, Annieka Marie T.; Ramirez, Sigrid Rayner M.||2324 BSIT (SJ) C4|covers + spine only
BSIT|IT|capstone|2024|high|ArTour: Interactive Guide Tour for Tourist in Manila|Bunite, Aaron A.; Galarido, Gabrielle Jillian M.; Samaniego, Kyla Y.; Sorita, Mari Louie S.||2324 BSIT (SJ) B3|covers + spine only
BSIT|IT|capstone|2024|high|Watchtower: Monitoring and Notification Water Level System for Marikina|Bulgalo, Luigi Kenneth B.; Del Castillo, Marian D.; Esguerra, Chicco Antonio B.; Marcelino, Simon Stan C.; Padua, John Michael S.||2324 BSIT (SJ) B2|cover + spine only
BSIT|IT|capstone|2024|high|Gift Recommendation System|Aranton, Maria Jessica Cris E.; Condillon, Maria Rina H.; Ortega, Sandra Bettina R.; Tabudlong, John Cedric V.|||cover only
BSIT|IT|capstone|2024|high|Sales and Inventory for the Consignment Product (SInCo)|Abenales, Randy T.; Doromal, Arturo T.; Gabarda, Christian M.; Punzalan, Lewis A.||2324 BSIT (SJ) A7|
BSIT|IT|capstone|2024|high|Polytechnic University of the Philippines San Juan Guidance Office: Web-Based System of Guidance Office with Online Counseling (PUPSJ-GO)|Andong, Shiela A.; Casta, Ryan Christian A.; Gecoso, Sony B.; Saligan, Nicole Faith L.; Tero, Prince Carlo V.||2324 BSIT (SJ) A6|
BSIT|IT|capstone|2024|high|Student Document Request System|Aseo, Aldrin D.; Corcilles, Uzias Uriel Vincenzo D.; Dela Cruz, Julito Vincent M.; Linga, Ivan Wally G.; Monter, Daniel Shelou S.||2324 BSIT (SJ) A5|
BSIT|IT|capstone|2024|high|Barangay E-Nexus: Smart Barangay Information Management System|Abirin, Sharifa Moniera J.; Guiling, Edrin Jeudiel M.; Melo, Shane Joshoua P.; Reambillo, Russel S.; Reyes, Bien Carlo N.|Mr. John Dustin Santos, MIT|2324 BSIT (SJ) A1|
BSPSYCH|PS|thesis|2026|high|Gentle Parenting as a Predictor of Emotional Well-Being: A Study Among Filipino Young Adults|Flores, Macy Joye O.; Laxamana, Rosemarie V.; Leal, Ronah Mae A.; Regoso, Angelica Colyn G.; Remola, Prezm Joy T.; Tungol, David I.|Inst. Angeline L. Pabilona||
BSPSYCH|PS|thesis|2025|high|Lived Experiences of Barangay Batis Residents in Flood-Prone Areas|Bambi, Cherry Mae S.; Escarta, Ralph Stephen M.; Reyes, Christian Angelo R.; Salva, Mikaela L.|Dr. Ian I. Llenares, RPm||
BSPSYCH|PS|thesis|2025|high|The Role of Sex in Employee Loyalty, Work-Life Balance, and Job Satisfaction of Selected Faculty Members in Higher Education Institutions|Acasio, Kyla Marie B.; Ilustrisimo, Deana Jayne L.; Magallanes, Izaac Lennin C.; Tabora, Jannette Joyce T.; Tiongson, Daisy C.|||
BSPSYCH|PS|thesis|2026|high|Therapy Speak and the Self-Concept: A Phenomenological Study on Filipino Gen Zers' Use of Psychological Jargon|Adriano, Andrea; Pacheco, Stephanie V.; Rivera, Gianne Emira E.|||
BSPSYCH|PS|thesis|2026|high|Rainbow Beyond the Golden Sunsets: Exploring the Integrity and Despair of the Golden Gays of Manila|Olanda, Antonio G., III; Avendaño, Prince Jomer G.; Cruz, Shaina Marie L.; Kiamco, Shekinah Kim A.; Majan, Jeffry R.; Maio, Grazielle Valerie C.; Oncita, Laramie C.; Tatel, Mae M.|Ms. Anna Madonna M. Arellano, LPT, RGC||
BSPSYCH|PS|thesis|2026|high|Exploring Fluidity: A Narrative Study on the Lived Experiences of Gender-Fluid Individuals|Castro, Geraldine Thea; Consuelo, Alea Kyla E.; Dizon, Jazzmin Cody S.; Paulo, Arielle Faith P.; Toledo, Sophia DC.; Vasquez, Deanna Maxine A.|Asst. Prof. Anna Madonna M. Arellano||no title page; abstract + copyright page
BSPSYCH|PS|thesis|2026|high|Voices Beyond the Silence: The Transformative Lives of the Aftercare Beneficiaries of CRIBS Foundation|De Mesa, Genniepher Kyle B.|Ma. Aurora De Leon||single author
BSPSYCH|PS|thesis|2026|high|A Comparative Analysis of Women's Commuting Stress and Well-Being on Public and Alternative Transportation|Balinton, Ma. Kristina Veronica F.; Estrella, Enrico P., III; Flores, Michael Adrian C.; Lugay, Maria Sophia Fiona G.; Raz, Lawrence M.|Inst. Angeline L. Pabilona||
BSPSYCH|PS|thesis|2026|high|Sacred but Queer: A Phenomenological Study on Social Identity and Role Conflict Among LGBTQ+ Pastors' Children|Abogado, Ivy Dalaine R.; Anapi, Shairra C.; Aniban, Jervin V.; Balunsat, Katrina Nissi T.; Benig, Cassidy C.; Sanchez, Marian Christina L.|Inst. Angeline L. Pabilona||
BSPSYCH|PS|thesis|2026|medium|Beyond the Pause: Psychological Impacts of Missed Milestones During the Pandemic Among Young Adults|Asprec, Angelica Eryl C.; Arellano, Elane Joy R.; Caoile, Joebel C.; Garduque, Marisheils P.; Triña, Trezia Mae R.; Yray, Keana P.|Ms. Anna Madonna M. Arellano||"Triña" read from OCR "Trifia"; check spelling
BSPSYCH|PS|thesis|2026|high|Exploring the Relationship of AI Usage and Attitudes to Cognitive Dissonance Among College Students of PUP San Juan|Balao, Hannah Jane G.; Dela Paz, Luis Jayven A.; Macairing, Johaynnah B.; Masanque, Omar O.; Sura, Ainnah P.|Mr. Ian Llenares, RPm, PhD||no title page; abstract + copyright page
BSPSYCH|PS|thesis|2024|high|Investigating the College Adjustment Profiles of PUP - San Juan Students Using the College Adjustment Scale Test: An Introspection|Allas, Aliah Feigh L.; Apa, Maricris Joy T.; Bumagat, Rizmarithe Ziyi Kish Zeth V.; Magtangob, Samuel Brylle T.; Tumpang, John Mark O.; Velasco, Jairuz Vince E.|Assoc. Prof. Anna Madonna M. Arellano, RGC||
BSPSYCH|PS|thesis|2024|high|Level of Satisfaction and Student Engagement Towards Holistic Development Among Graduating Students Batch 2023 for Student Affairs and Services in a State University in San Juan City|Clarin, Jovelyn F.; Dela Cruz, Troy Adriani T.; Pedrosa, Sheryl S.; Tabago, Jasfrey Alyssa|Assoc. Prof. Anna Madonna M. Arellano, RGC||no title page; from the abstract
BSPSYCH|PS|thesis|2024|high|Positive Reinforcement as Behavior Modification for Children with Intellectual Disabilities in the City of San Juan: An Analysis|Delos Santos, Han-eul Cassie C.; Liclican, Joana Marie C.; Sequez, Julievie P.; Dela Cruz, Marc Robert R.|Anna Madonna Arellano, MAP, LPT, RGC||cover + abstract
BSPSYCH|PS|thesis|2024|high|Exploring the Association Between Self-Concept and Academic Profile of Polytechnic University of the Philippines-San Juan College Students: An Analytical Study|Erfe, Shekinah Gwyyol P.; Gabilo, Zion Marx A.; Mendeja, Mariane Rose B.; Ng, Jhan Alexsay Gabrielle L.|Assoc. Prof. Anna Madonna M. Arellano, RGC||
BSPSYCH|PS|thesis|2024|high|Levels of English-Speaking Anxiety Among Bachelor of Secondary Education Major in English Students of Polytechnic University of the Philippines-San Juan City Campus: A Basis for Proposing an Enhancement Program|Garcia, Stephany Anne P.; Cananea, Julienne Eunice A.; Paglinawan, Lonelyn G.; Claro, Mariel A.; Custodio, Mae Charloute Sharon C.; Bartolata, Michaela B.|Anna Madonna M. Arellano, MAP, LPT, RGC||a BS Psychology thesis about BSED students (degree line says BS Psychology)
BSPSYCH|PS|thesis|2024|high|Bionic Reading on the Reading Comprehension of Grade 3 Learners at San Juan City Integrated School: A Proposed Extension Program|Herrera, Angelica Kaye U.; Colinares, Nemia M.; Pongcol, Lady Lee; Reyes, Ryan B.; Tataro, Ryo Omarh Nikolav|||Pongcol and Tataro checked on the title page and cover (OCR dropped them)
BSPSYCH|PS|thesis|2024|medium|A Case Study of Risk-Taking Behavior of Teenage Mothers in Barangay Batis, San Juan City: A Basis for Youth Development Enhancement Program|Macha, Rhose V.; Absalon, Jehan Alexis F.; Gabilan, Jim Marianne; Lariosa, Aaliyah Diorgette R.|Assoc. Prof. Anna Madonna M. Arellano, MAP, LPT, RGC||no title page; title from the abstract (cover words it "...Behaviors of the Teenage Mother... Enhancement of Youth Development Programs")
BSPSYCH|PS|thesis|2024|high|An Exploratory Case Study of Children in Conflict with the Law at Bahay Pag-asa, City of San Juan|Medios, Allana Eigmae M.; Maghanoy, Hannah Sophia A.; Naval, Lian Reigne Y.; Regoya, Danielle Rain L.; Sillon, Sophia Mae B.|||
BSPSYCH|PS|thesis|2025|high|Lived Experiences: The Challenges and Coping Mechanisms of 2nd Year PUPSJ Students Who Lived Outside Luzon|Rocaberte, Jennifer R.; Salanguste, Rubelyn O.; Aranar, John Everson C.; Lemoncito, Ferds Reniel G.; Pedroso, Jillenn S.; Quihano, Reign Krissie P.|||
BSPSYCH|PS|thesis|2025|high|Regressing Emotional Intelligence and Self-Concept: A Basis for Psychosocial Program Proposal|Nabong, Zoe Nicolle C.; Jacla, Ma. Victoria A.; Ramirez, Denisse Mae O.; Rocha, Bricks Benedict N.; Tapiceria, Alexis M.|||
BSPSYCH|PS|thesis|2025|high|Resiliency, Coping Strategies and Mental Well-Being of House Fire Victims in San Juan City: A Basis for Ongoing Community-Based Mental Health Programs|Torres, Mariah Juliana E.; Barcenas, Tracy Mae M.; Castillo, Michaela Francine G.; Diezmo, Ma. Christina B.; Estoque, Angela Carla M.; Ico, Julianne Denise B.|Assoc. Prof. Anna Madonna M. Arellano, MAP, LPT, RGC||no title page; from the abstract
BSPSYCH|PS|thesis|2025|high|Babae Arangkada: Women Motorcycle Drivers' Risk, Coping, and Resiliency as Basis for Health and Wellness Program Proposal|Buce, Edward D.; Jalina, Shayne Christine I.; Morilla, Claire Jane D.; Salvador, Leopoldo Gil G.; Yabut, Althea Ursula R.|||
BSENT|EN|thesis|2026|high|OkoPan: A Business Plan|Bayanay, Mary Jet V.; Ignacio, Angeline D.; Lleva, Janelle E.; Tejoso, Jeyverzon C.|Asst. Prof. Peter Glenn Biason||ENTR 402 Business Plan Implementation 2; title = brand name (no other title printed)
BSENT|EN|thesis|2026|high|Chewrrito: A Business Plan|Bufe, Mika Ella Mae A.; Leona, Jenny A.; Madla, Juan Miguel M.; Mariano, Christine Jene E.|Asst. Prof. Peter Glenn Biason||ENTR 20115 Business Plan Implementation 2
BSENT|EN|thesis|2026|high|Maluspud: A Business Plan|Lim, Roshie Anne D.; Rubilla, Renel D.; Salazar, Aingecel Jae Q.; Tanaliga, Pia Lorraine Q.; Vicencio, Valour Paul V.|Asst. Prof. Peter Glenn Biason||ENTR 402 Business Plan Implementation 2
BSENT|EN|thesis|2025|high|Krewsina Blend: A Business Plan|Salmo, Allex P.; Quinain, Kasandra S.; Reyes, Geraldine Ann; Sandalan, James L.; Villanueva, Andrea Irish P.|Prof. Rizza Valdez-de Vera||ENTR 20115 Business Plan Implementation 2
BSENT|EN|thesis|2025|high|Shaffle: A Business Plan|Carmelo, Ronelyn; Delos Angeles, Rhodora S.; Esmalla, Apple Mae M.; Rollan, Gabriella; Sandoy, Samm|Ms. Rizza Valdez-de Vera||ENTR 20115; Shaffle Croissant + Waffle
BSENT|EN|thesis|2025|high|Casa Queso: A Business Plan|Mendoza, Angelica D.; Odejerte, Cristina E.; Ramirez, Cyrill Mae T.; Romero, Queenie Margarette R.; Toroc, Jadewin Faye T.|Prof. Rizza Valdez-de Vera||ENTR 20115
BSENT|EN|thesis|2025|high|Tostadas: A Business Plan|De Jesus, Rhenoah; Espayos, Clavilyn R.; Mercado, Mary Grace G.; Pascual, Kate Louise A.; Ruiz, Cy A.|Prof. Rizza Valdez-de Vera||ENTR 20115; Tostadas Filipino Grilled Sandwich
BSENT|EN|thesis|2025|high|Early Brew: A Business Plan|Britt, Kyle B.; Movilla, Marjorie Q.; Racoma, Ruth N.; Santos, Aevril Lavigne S.; Vistal, Diana Jone F.|Prof. Rizza Valdez-de Vera||ENTR 20115
BSENT|EN|thesis||medium|Morsel: A Business Plan|Abraham, Gelyn; Cristobal, Denielle; Dizon, Sharlyn; Flores, Jasmin; Redondo, Jennifer; Santos, Christian|||no year or adviser on the photographed page (4-2 BS Entrepreneurship)
BSENT|EN|thesis|2024|medium|Modern Taho Holikana: A Business Plan|De Chavez, John Miguel L.; Iso, Kyle G.; Lagpad, Patrick Andrew S.; Salazar, Gabriel; Villas, Danielle Anne T.|Asst. Prof. Peter Glenn Biason||title read from the logo only
BSENT|EN|thesis|2024|high|Banamer: A Business Plan|Espinosa, Ellaine; Mendoza, Kassandra K.; Recla, Krizha Rose A.|Ms. Rizza Valdez-de Vera||read from the cover
BSENT|EN|thesis|2024|medium|MASY: A Business Plan|Alcaide, Mary Cristyl D.; Beltran, Shere Maine G.; Dela Cruz, Jihan Andrea E.; Luz, Miguel Salvador M.; Tamayo, Ashley Y.|Prof. Rizza Valdez-de Vera||read from a glossy cover; names confirmed on the resume list, middle initials from the cover
"""

SETS_BY_EYE = {
    # copies seen for the bound BSIT capstones and the BSENT business plans, counted on the contact sheets
    # (separate covers / title-page sets / spine shots); the gold-foil covers and REDMI photos defeat the OCR
    "AppealEase: An Online E-Filing and Case Management System for the Court of Appeals": 1,
    "A Tech-Forward Approach to GUFC Solane's Sales and Inventory System with Barcode and Serial Number Integration": 2,
    "IskoolToura PASIGology: An AR-Based Mobile Application Highlighting the Historical and Cultural Heritage of Pasig City": 2,
    "D'Villager: A Subdivision Management System for Pamahay Village San Jose, Rodriguez, Rizal": 2,
    "Digitizing Tenant Billing and Communication: A Cloud-Based Solution for Residential Apartments": 2,
    "KLynX+: Modernizing Barangay Medical Records Through Intuitive Web and Mobile Platforms for Improved Data Management and Patient Care": 3,
    "Production Management System": 1,
    "Health Me!: A Gamification Application for Physical Therapy": 2,
    "DAZSMA-SAMS: School Assets Management System": 2,
    "ClicknHire: A Web-Based E-Recruitment Platform for Bayloni Manpower Services": 1,
    "e-Tapon Mo, Kita Ko: A Waste Segregation System": 2,
    "RequEase: An Interactive Request Assistance for Barangay Addition Hills": 3,
    "ALPAS: Telemental Health System": 2,
    "JuanTapp: A Mobile Application for Emergency Responses": 1,
    "2-in-1 Inventory and Sales Management System for Recare": 3,
    "An Online Web-Based Point of Sales and Inventory Management of Wisehunt Trading Company": 2,
    "MÑZ MotoHub: A Web-Based Sales and Inventory Management System": 2,
    "Home Dreamers: A Real Estate Web-Based System for Home Dreamers Reality and Development Corporation": 3,
    "SnapGuide: An Itinerary and Transportation-Focused Travel Guide Application": 3,
    "ArTour: Interactive Guide Tour for Tourist in Manila": 2,
    "Watchtower: Monitoring and Notification Water Level System for Marikina": 1,
    "Gift Recommendation System": 1,
    "Sales and Inventory for the Consignment Product (SInCo)": 1,
    "Polytechnic University of the Philippines San Juan Guidance Office: Web-Based System of Guidance Office with Online Counseling (PUPSJ-GO)": 2,
    "Student Document Request System": 2,
    "Barangay E-Nexus: Smart Barangay Information Management System": 2,
}

COLS = ["program", "folders", "type", "year", "conf", "title", "authors", "adviser", "call", "note"]

THESES = [dict(zip(COLS, line.split("|"))) for line in ROWS.strip().splitlines()]
for _t in THESES:
    _t["folders"] = _t["folders"].split(",")
    if _t["program"] == "BSENT":
        SETS_BY_EYE[_t["title"]] = 1   # every business plan was photographed once (cover and/or title page)

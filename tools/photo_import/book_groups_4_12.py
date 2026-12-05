"""
Transcription of the 4-12 photo batch (read by eye from contact sheets, cross-checked against OCR).
Same format as book_groups_3_23_3036.py: one entry = one physical copy.

  folder   key into FOLDERS (the phase1 batch name)
  photos   (first, last) file-name fragments, inclusive, in shooting order; or a list of fragments
  list     always None
  acc      accession number exactly as read (stamp / barcode sticker / handwritten), None if not visible
  ph       (filipino_author, ph_published, ph_subject)
  conf     high = read clearly; medium = one detail inferred; low = needs a look by the librarian

Books already catalogued carry the catalog's title and author (# = book id) so the duplicate check matches them.
Entries marked "FILL?" are catalogued books whose only copy has no accession number: the number read here
probably belongs on that copy (the duplicate check holds them for review; nothing is added by default).
Photos of this batch interleave with the 3-23-3036 batch (alternate IMG numbers were imported there).
"""

FOLDERS = {
    "AL": "Alexis",
    "TR": "Trunks/1",
    "G21": "Gio/2nd row 1st colums",
    "G22": "Gio/2nd row 2nd column",
    "A1": "New Acquisitions/1st Row 1st Column/Alexis",
    "B11": "New Acquisitions/1st Row 1st Column/Book 1.1",
    "BK2": "New Acquisitions/1st Row 1st Column/Books2",
    "A2": "New Acquisitions/1st Row 2nd Column/Alexis",
    "R2": "New Acquisitions/2nd Row 1st Column/Books",
    "R22": "New Acquisitions/2nd Row 2nd Column",
    "R3": "New Acquisitions/3rd Row 1st Column/Alexis",
    "R3T": "New Acquisitions/3rd Row 1st Column/trunks",
    "R32": "New Acquisitions/3rd Row 2nd Column",
    "TOP": "New Acquisitions/top shelves",
}

REX = "Rex Book Store, Inc."
BUGHAW = "Bughaw, an imprint of Ateneo de Manila University Press"
TUTTLE = "Tuttle Publishing"
PH = (True, True, True)
PH_AUTHOR_SUBJ = (True, False, True)
FOREIGN = (False, False, False)


def have(folder, photos, title, author, acc=None, acc_src="", **kw):
    """A copy of a book that is already catalogued (title/author as in the catalog)."""
    return dict(folder=folder, photos=photos, list=None, acc=acc, acc_src=acc_src, title=title, author=author,
                ph=kw.pop("ph", FOREIGN), conf=kw.pop("conf", "high"), **kw)


def new(folder, photos, title, author, acc=None, acc_src="", **kw):
    """A copy of a book that is not in the catalog yet."""
    return dict(folder=folder, photos=photos, list=None, acc=acc, acc_src=acc_src, title=title, author=author, **kw)


GROUPS = [
    # ------------------------------------------------------------ Gio / 2nd row 1st colums
    have('G21', ['135444'], 'International Business', 'Charles W.L. Hill & G. Tomas M. Hult', note='cover only'),  # #507
    have('G21', ('135559', '135632'), 'International business and trade', 'Norma Dy Lopez-Mariano', note='cover + contents only'),  # #753
    have('G21', ('135657', '135930'), 'Strategic Business Analysis', 'Eunice Q Areola, PH.d. HSG, Romoncito P Javier, DBA, Fernando V Trinidad, DBA', note='cover + contents only'),  # #787
    have('G21', ('140053', '140426'), 'Outsourcing: A Complete Guide', 'Unknown Author', note='contents only'),  # #503
    have('G21', ('140454', '140657'), 'Compensation Administration', 'Cynthia A Zarate, DBA', note='cover + contents only'),  # #786
    have('G21', ('140820', '140908'), 'Transportation management', 'Donesa, L.U.', acc='24-040741', acc_src='stamp', ph=PH),  # #433
    have('G21', ('140926', '141238'), '[Microsoft] Project 2019 for dummies', 'Cynthia Snyder Dionisio', acc='24-043316', acc_src='sticker'),  # #407
    have('G21', ('141244', '141354'), 'A course module for national service training program I (NSTP I)', 'Ferrer, R.M.', acc='24-039774', acc_src='stamp', ph=PH),  # #431

    # ------------------------------------------------------------ Gio / 2nd row 2nd column
    have('G22', ('142101', '142215'), 'Microsoft 365 For Dummies, 1st ed.', 'Jennifer Reed', acc='043300', acc_src='stamp'),  # #412
    have('G22', ['142226', '142235', '142254', '142303', '142403', '142416'], 'Access For Dummies, 1st ed.', 'Laurie Ann Ulrich, Ken Cook', acc='043277', acc_src='stamp', note='043277 is on record twice: #410 and #785 (Access for Dummies catalogued twice) - not changed'),  # #410
    have('G22', ['142426'], 'Office 2019 all-in-one', 'Peter Weverka', acc='24-043292', acc_src='sticker'),  # #411
    have('G22', ('142504', '142558'), 'Accounting disrupted : how digitalization is changing finance', 'Al Bhimani', acc='042526', acc_src='stamp', conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; call HF 5636 .B41 2021'),  # #754
    have('G22', ('142739', '143029'), '[Accounting for special transactions]', 'Zeus Vernon B. Millan', note='cover + contents only'),  # #756
    have('G22', ('143555', '143814'), 'Professional development and applied ethics', 'Cabulay, D. A.', acc='24-040600', acc_src='stamp', ph=PH),  # #434
    have('G22', ('143835', '144041'), 'Accounting research methods', 'Danny Araneta Cabulay', note='cover + contents only'),  # #758
    have('G22', ('144155', '144407'), 'Professional development and applied ethics', 'Cabulay, D. A.', ph=PH, note='cover + contents only'),  # #434
    have('G22', ('144450', '144524'), 'RFBT : regulatory framework for business transactions : CPA MCQ reviewer. Part I', 'Andrix D. Domingo', acc='24-039266', acc_src='stamp', ph=PH),  # #761
    have('G22', ('144545', '144614'), 'RFBT : regulatory framework for business transactions : CPA MCQ reviewer. Part II', 'Andrix D. Domingo', ph=PH, note='contents only'),  # #762
    have('G22', ['150047'], 'HBR Guide to Thinking Strategically', 'Unknown Author', note='cover only'),  # #504
    have('G22', ['150110'], 'Crafting & Executing Strategy', 'Thompson, Peteraf, Gamble, Strickland', acc='22-035430', acc_src='sticker'),  # #484
    have('G22', ('150236', '150343'), 'Foundations of Business', 'Pride, Hughes, Kapoor', note='contents + sticker c.1, number not legible'),  # #530
    have('G22', ('150424', '150616'), 'Principles of Business', 'Dlabay, Burrow, Kleindl', acc='22-036096', acc_src='sticker'),  # #531
    have('G22', ('151541', '151604'), 'Fundamentals of Supply Chain Theory', 'Lawrence V. Snyder, Zuo-Jun Max Shen', acc='22-035441', acc_src='sticker'),  # #505
    have('G22', ('151650', '151723'), 'Corporate Social Responsibility', 'Michael Blowfield, Alan Murray', acc='22-035417', acc_src='stamp'),  # #506

    # ------------------------------------------------------------ 1st Row 1st Column / Alexis
    have('A1', ('IMG_0189', 'IMG_0192'), "Japan : your guide to Japan's best sights for every budget (Tuttle travel pack)", 'Rob Goss, Judith Clancy', acc='24-042455', acc_src='stamp', conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; ISBN 9784805314746; NB catalog #593 (Routledge handbook) carries 42455'),  # #663
    have('A1', ('IMG_0246', 'IMG_0278'), 'Tour and travel management', 'Herrera, M.D.', acc='24-040762', acc_src='stamp', ph=PH),  # #428
    have('A1', ('IMG_0280', 'IMG_0288'), 'Tour and travel management', 'Herrera, M.D.', ph=PH, note='cover + contents, stamp not photographed'),  # #428
    have('A1', ('IMG_0289', 'IMG_0296'), 'Tourism and hospitality marketing', 'Gatchalian-Badilla, M.C.G.', acc='24-040859', acc_src='stamp', ph=PH),  # #430
    have('A1', ('IMG_0298', 'IMG_0311'), 'Tourism and hospitality marketing', 'Gatchalian-Badilla, M.C.G.', acc='24-040860', acc_src='stamp', ph=PH),  # #430
    have('A1', ['IMG_0313'], 'Tourism and hospitality marketing', 'Gatchalian-Badilla, M.C.G.', acc='24-040862', acc_src='stamp', ph=PH),  # #430
    have('A1', ('IMG_0315', 'IMG_0323'), 'Tourism policy planning and development', 'Cruz, R.G.', acc='24-040679', acc_src='stamp', ph=PH),  # #429
    have('A1', ('IMG_0325', 'IMG_0328'), 'Tourism policy planning and development', 'Cruz, R.G.', ph=PH, note='cover + back sticker G 155.A75 .C78 2022, barcode not legible'),  # #429
    have('A1', ['IMG_0340'], 'A course module for teaching physical education and health in the elementary grades', 'Vince R. Del Rosario, Ruzzel M. Diego, Joel B. Faustino, Rowel S. Paderna; Greg Tabios Pawilen, coordinator', acc='24-040093', acc_src='stamp', ph=PH),  # #668
    have('A1', ['IMG_0347'], 'Leisure Services Management', 'Amy R. Hurd, Robert J. Barcelona, Jo An M. Zimmermann, Janet Ready', acc='00000234', acc_src='stamp'),  # #483
    have('A1', ('IMG_0352', 'IMG_0357'), 'Introduction to theory-driven program evaluation : culturally responsive and strengths-focused applications, Second edition', 'Stewart I. Donaldson', note='cover + contents only'),  # #406
    have('A1', ('IMG_0360', 'IMG_0366'), 'Crisis and inequality : the political economy of democratic capitalism', 'Mattias Vermeiren', acc='24-042636', acc_src='stamp'),  # #669
    have('A1', ('IMG_0373', 'IMG_0381'), 'Basic microeconomics (Philippine edition)', 'William J. Baumol, Alan S. Blinder, John L. Solow', acc='039566', acc_src='stamp'),  # #670

    # ------------------------------------------------------------ 1st Row 1st Column / Book 1.1, Books2
    have('B11', ('IMG_4320', 'IMG_4322'), 'Cool Tokyo guide', 'Abby Denson', acc='042450', acc_src='stamp'),  # #784
    have('B11', ('IMG_4323', 'IMG_4327'), 'Heritage tourism', 'Cabulay, D. A.', acc='24-040839', acc_src='stamp', ph=PH),  # #424
    have('B11', ('IMG_4329', 'IMG_4346'), 'Heritage tourism', 'Cabulay, D. A.', acc='24-040840', acc_src='stamp', ph=PH),  # #424
    have('B11', ('IMG_4350', 'IMG_4353'), 'Entrepreneurship in tourism and hospitality', 'Areola, E.M.Q.', acc='24-040801', acc_src='stamp', ph=PH),  # #425
    have('B11', ['IMG_4356'], 'Entrepreneurship in tourism and hospitality', 'Areola, E.M.Q.', acc='24-040802', acc_src='stamp', ph=PH),  # #425
    have('B11', ('IMG_4362', 'IMG_4367'), 'Research in tourism', 'Cornell, G.B.', acc='24-040822', acc_src='stamp', ph=PH),  # #426
    have('B11', ('IMG_4394', 'IMG_4397'), 'Religious festivals in contemporary Southeast Asia', 'Patrick Alcedo, Sally Ann Ness, Hendrik M.J. Maier (Eds.)', note='cover + contents only'),  # #678
    have('BK2', ('133235', '133617'), 'Research in tourism', 'Cornell, G.B.', acc='24-040820', acc_src='stamp', ph=PH),  # #426
    have('BK2', ('133818', '134208'), 'Global culture and tourism geography', 'Donesa, Lynn U.', acc='24-040900', acc_src='stamp', ph=PH),  # #427

    # ------------------------------------------------------------ 1st Row 2nd Column / Alexis (interleaved with the 3-23-3036 batch)
    have('A2', ('IMG_0557', 'IMG_0560'), 'Foundations of special and inclusive education', 'Cristina Nieves Aligada-Halal, Marie Rose A. Yusoo, Cristina Roweena S. Padilla, Clarisse Carmelita Mariano-Ligon', ph=PH, note='cover + contents only'),  # #679
    have('A2', ('IMG_0564', 'IMG_0568'), 'A course module for teaching visual arts in the elementary grades', 'Unknown Author', ph=PH, note='cover + contents only'),  # #680
    have('A2', ('IMG_0569', 'IMG_0578'), 'A course module for art appreciation', 'Carmelito Nomer S. Abolencia, Kate O. Robino, Daisy Joy A. Negado, Antonino A. Sales Jr., et al.', ph=PH, note='cover + contents only'),  # #681
    have('A2', ('IMG_0581', 'IMG_0582'), 'A course module for teaching learners with developmental disabilities', 'Manuel, S. J.', acc='24-040333', acc_src='stamp', ph=PH),  # #444
    have('A2', ('IMG_0585', 'IMG_0589'), 'A course module for understanding gifted and talented learners', 'Pawilen, G.T.', ph=PH, note='cover + contents only'),  # #443
    have('A2', ('IMG_0590', 'IMG_0595'), 'A course module for teaching learners with sensory and physical disabilities', 'Sheena Jade G. Manuel, Isabelle S. Sibayan, Lara Hanna Stephanie R. Estrada', ph=PH, note='cover + contents only'),  # #682
    have('A2', ('IMG_0597', 'IMG_0600'), '[Course module on inclusive education in early childhood settings]', 'Marie Rose Atte-Yuson, Clarisse Carmelita Mariano-Ligon, Cristina Nieves Aligada-Halal, Cristina Roweena S. Padilla', acc='24-040233', acc_src='stamp', ph=PH),  # #683
    have('A2', ('IMG_0603', 'IMG_0606'), 'A course module for language programs and policies in multilingual societies', 'Lim, J.M.A.', acc='24-040313', acc_src='stamp', ph=PH),  # #445
    have('A2', ('IMG_0607', 'IMG_0613'), 'The SAGE handbook of inclusion and diversity in education', 'Matthew J. Schuelka, Christopher J. Johnstone, Gary Thomas, Alfredo J. Artiles (Eds.)', note='cover + contents only'),  # #684
    have('A2', ('IMG_0614', 'IMG_0625'), 'Microsoft powerpoint for dummies', 'Doug Lowe', acc='043309', acc_src='stamp'),  # #413
    have('A2', ('IMG_0628', 'IMG_0630'), 'Keywords : essays on Philippine media cultures and neocolonialisms', 'Rolando B. Tolentino', ph=PH, note='contents + back sticker P 94.65 .P6 T65 2016, barcode not legible'),  # #685
    have('A2', ('IMG_0634', 'IMG_0641'), 'Foreign language I : basic french for hospitality management and tourism I', 'Galinato-Tomas, M.G.', ph=PH, note='contents + back, number not legible'),  # #447
    have('A2', ('IMG_0642', 'IMG_0649'), 'Foreign language I : basic french for hospitality management and tourism I', 'Galinato-Tomas, M.G.', acc='24-040662', acc_src='stamp', ph=PH),  # #447
    have('A2', ('IMG_0653', 'IMG_0660'), 'Foreign language II : basic french for hospitality management and tourism II', 'Galinato-Tomas, M.G.', ph=PH, note='covers only'),  # #448
    have('A2', ('IMG_0662', 'IMG_0670'), 'Purposive communication in English', 'Cecilia A. Suarez, Marianne Rachel G. Perfecto, Maria Luz Elena N. Canilao, Devi Benedicte I. Paez', ph=PH, note='cover + contents only'),  # #686
    have('A2', ('IMG_0671', 'IMG_0675'), 'Teaching ESL/EFL listening and speaking, Second edition', 'Jonathan M. Newton', acc='24-043244', acc_src='stamp'),  # #415
    have('A2', ('IMG_0677', 'IMG_0682'), 'Collaborating for English learners : a foundational guide to integrated practices, Second edition', 'Andrea Honigsfeld, Maria G. Dove', acc='24-043198', acc_src='stamp'),  # #414
    have('A2', ('IMG_0683', 'IMG_0688'), 'Activities and exercises for teaching English pronunciation', 'Adam Brown', acc='24-043189', acc_src='stamp'),  # #416
    have('A2', ['IMG_0692'], 'Ibong Adarna : unang yugto', 'Paolo Ven Paculan (Ed.)', acc='22-041178', acc_src='stamp', ph=PH),  # #687
    have('A2', ('IMG_0697', 'IMG_0699'), 'Chabacano... for everyone : a guide to the Chabacano language', 'Enrique R. Escalante', ph=PH, conf='low', note='contents + back sticker PL 5651 .E833 2005 c.1; barcode not legible - catalogued copy has no accession number either'),  # #688
    have('A2', ['IMG_0701'], 'Bagay : gabay sa pagsulat sa wikang Filipino', 'Alvin B. Yapan (Ed.)', acc='041163', acc_src='stamp', ph=PH),  # #689
    have('A2', ('IMG_0711', 'IMG_0727'), '[Pagtuturo ng Filipino - teksbuk sa pagtuturo at pananaliksik sa wika]', 'Lydia Buenafe Liwanag', ph=PH, note='cover + pages only'),  # #691
    have('A2', ('IMG_0733', 'IMG_0735'), 'World of Andong Agimat', 'Arnold Arre', acc='24-042299', acc_src='stamp', ph=PH),  # #789
    have('A2', ('IMG_0743', 'IMG_0760'), 'Tagalog for beginners : an introduction to Filipino, the national language of the Philippines', 'Joi Barrios', note='cover + pages only'),  # #693
    have('A2', ('IMG_0762', 'IMG_0768'), 'Lilok ng lilo : mga tula', 'Lamberto E. Antonio', ph=PH, note='cover + contents only (delivery label 24-PB-059)'),  # #696
    have('A2', ['IMG_0771'], 'Florante at Laura : kritikal at interaktibong edisyon', 'Paolo Ven Paculan (Ed.)', acc='041168', acc_src='stamp', ph=PH),  # #697
    have('A2', ['IMG_0776'], 'Interpreting Rizal', 'Caroline S. Hau, Takashi Shiraishi', ph=PH, note='cover only'),  # #698
    have('A2', ('IMG_0779', 'IMG_0781'), 'Virgin muli po ako : mga dulang may isang yugto', 'Reuel M. Aguila', ph=PH, note='cover + contents only'),  # #699
    have('A2', ('IMG_0785', 'IMG_0787'), 'Batang Rizal at iba pang dula', 'Christine S. Bellen', acc='041203', acc_src='stamp', ph=PH, conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; back sticker PL 6058.7 .B45 2016 c.1'),  # #700
    have('A2', ('IMG_0788', 'IMG_0792'), 'Janus Silang and the monster of Tabon', 'Edgar Calabia Samar', acc='24-042172', acc_src='barcode sticker', ph=PH),  # #701
    have('A2', ('IMG_0793', 'IMG_0795'), 'Mythology class : supernatural folk heroes from the Philippines', 'Arnold Arre', acc='042289', acc_src='stamp', ph=PH),  # #702
    have('A2', ('IMG_0800', 'IMG_0802'), 'Muros : Manila behind walls : the case of the cemetery girl', 'Paolo Chikiamco, Borg Sinaban', acc='042202', acc_src='stamp', ph=PH),  # #704
    have('A2', ['IMG_0804'], 'The black bestiary : a phantasmagoria of monsters and myths from the Philippines', 'David Hontiveros, Budjette Tan, Kajo Baldisimo, et al.', acc='042259', acc_src='stamp', ph=PH_AUTHOR_SUBJ, note='second copy: #705 has 24-042253 on record; the cover (IMG_0803) was in the 3-23-3036 batch; ISBN 9780804855785'),  # #705
    have('A2', ('IMG_0806', 'IMG_0807'), 'After Lambana : a graphic novel : myth and magic in Manila', 'Eliza Victoria, Mervin Malonzo', ph=PH, note='cover only'),  # #706
    have('A2', ('IMG_0809', 'IMG_0810'), 'Dwellers : a novel', 'Eliza Victoria', acc='042141', acc_src='stamp', ph=PH),  # #707
    have('A2', ('IMG_0818', 'IMG_0821'), 'Queen of the universe : a novel', 'Pia Wurtzbach', acc='042222', acc_src='stamp', ph=PH),  # #709
    have('A2', ('IMG_0823', 'IMG_0824'), 'Alternative alamat : myths and legends from the Philippines : an anthology', 'Paolo Chikiamco (Ed.)', acc='042122', acc_src='barcode sticker (24042122)', ph=PH),  # #710
    have('A2', ('IMG_0826', 'IMG_0828'), 'Biyaheng Pinoy : a Mindanao travelogue', 'Edilberto N. Alegre', ph=PH, note='pages only'),  # #711
    have('A2', ('IMG_0830', 'IMG_0832'), 'The Philippines is in the heart : stories', 'Carlos Bulosan; introduction by E. San Juan Jr.', acc='041198', acc_src='stamp', ph=PH, conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; call PR 9550.8 .B85 2017 c.1'),  # #712
    have('A2', ('IMG_0833', 'IMG_0836'), 'Di Achichuk : poems and images from Batanes', 'Dorian S. Merina', acc='041128', acc_src='stamp', ph=PH),  # #713
    have('A2', ('IMG_0841', 'IMG_0843'), 'Children of Bathala', 'Arnold Arre', acc='042269', acc_src='stamp', ph=PH),  # #791
    have('A2', ['IMG_0845'], "Pan de sal saves the day : a Filipino children's story", 'Norma Olizon-Chikiamco; illustrated by Mark Salvatus', ph=PH, note='copyright page - accession stamp left blank'),  # #715
    have('A2', ('IMG_0847', 'IMG_0849'), 'Pan de Sal Saves the Day Activity Book', 'Norma Olizon-Chikiamco, Mark Salvatus', acc='24-042820', acc_src='sticker', ph=PH),  # #792
    have('A2', ['IMG_0854'], "Filipino children's favorite stories : fables, myths and fairy tales", 'Liana Romulo (retold by); illustrated by Joanne de Leon', ph=PH, note='stamp only partly visible (0421..) - #717 has 24-042152'),  # #717
    have('A2', ('IMG_0856', 'IMG_0859'), 'Maria Orosa freedom fighter : scientist and inventor from the Philippines', 'Norma Olizon-Chikiamco; illustrated by Mark Salvatus', ph=PH, note='cover only'),  # #718
    have('A2', ('IMG_0861', 'IMG_0869'), 'A Course Module For Science, Technology, and Society', 'Eden Joy Pastor Alata, Mark Joseph Tumada Calano, Greg Tabios Pawilen', ph=PH, note='cover + contents only'),  # #793
    have('A2', ('IMG_0871', 'IMG_0894'), 'A course module for teaching math in the intermediate grades', 'Gusano, Riza C.', acc='24-040473', acc_src='stamp', ph=PH),  # #449

    # ------------------------------------------------------------ 2nd Row 1st Column / Books
    have('R2', ('135427', '140645'), 'International Marketing', 'Baack, Czarnecka & Baack', acc='22-034912', acc_src='stamp + sticker'),  # #508
    have('R2', ('140734', '141004'), 'Governance, business ethics, risk management, and internal control', 'Jesse Rey L. Meneses, Eugenio V. Villaceran', acc='24-039526', acc_src='stamp', ph=PH, conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; call HF 5387 .M46 2022 c.1'),  # #722
    have('R2', ('141025', '141334'), 'Marketing', 'Paul Baines, Chris Fill, Sara Rosengren, Paolo Antonetti', acc='035432', acc_src='stamp'),  # #509
    have('R2', ('141415', '141615'), 'Human-driven experience : the battle for trust in the digital age', 'Robert Harles', note='stamp shows through the page (04302x) - #408 has 24-043026'),  # #408
    have('R2', ('141637', '142007'), '3G Handy Guide: Sales Management', 'Unknown Author', acc='22-036093', acc_src='sticker'),  # #510
    have('R2', ('142021', '142439'), 'Research Methods in Human Resource Management', 'Valerie Anderson, Rita Fontinha & Fiona Robson', acc='034901', acc_src='stamp'),  # #511
    have('R2', ('142814', '143130'), 'Microsoft Dynamics 365 for dummies', 'Renato Bellu', acc='24-043285', acc_src='stamp'),  # #409

    # ------------------------------------------------------------ 2nd Row 2nd Column
    have('R22', ('165451', '165534'), 'Computer Graphics and Multimedia', 'Udit Argarwal', conf='low', note='stamp reads 043356 (last digit overprinted, could be 8); #799 has 043358 - same copy with a typo, or a 2nd copy? held'),  # #799
    have('R22', ('165540', '165653'), 'Fundamentals of Computers and Information Technology', 'Akhilesh Kumar Sahu', acc='043370', acc_src='stamp'),  # #800
    have('R22', ('165700', '165733'), 'Computer architecture : a quantitative approach', 'John L. Hennessy, David A. Patterson', acc='043351', acc_src='stamp'),  # #801
    have('R22', ('165740', '165832'), 'Illustrated Handbook of Operating Systems', '3G E-Learning LLC, USA', acc='043380', acc_src='stamp'),  # #802
    have('R22', ('165839', '170017'), 'Operating systems', 'Vijay Shukla', acc='BL-00000429', acc_src='sticker'),  # #798
    have('R22', ('170151', '170221'), 'Guide to operating systems', 'Greg Tomsho', acc='24-043375', acc_src='stamp'),  # #764
    have('R22', ('170250', '170420'), 'Operating system', 'Suchi Jain', acc='043385', acc_src='stamp'),  # #765
    have('R22', ('170425', '170452'), 'Secure searchable encryption and data management', 'Brij B. Gupta, Mamta', acc='043028', acc_src='stamp'),  # #418
    have('R22', ('170514', '170642'), 'Designing big data platforms', 'Yusuf Aytas', note='cover + contents only'),  # #766
    have('R22', ('170705', '170810'), 'Blockchain, big data and machine learning : trends and applications', 'Neeraj Kumar, N. Gayathri, Md. Arafatur Rahman and B. Balamurugan (Eds.)', acc='043034', acc_src='stamp'),  # #417
    have('R22', ('170826', '170836'), 'A course module for teaching math in primary grades', 'Gusano, Riza C.', acc='24-040493', acc_src='stamp', ph=PH),  # #450
    new('R22', ('170842', '171011'), 'Statistical analysis with software applications', 'John Paolo R. Rivera', acc='24-039241', acc_src='stamp', publisher=REX, year=2023, edition='First edition', isbn='9786210446661', call='QA 276 .R58 2023', ph=PH, conf='high', note='reprinted June 2023; call number handwritten on the title page verso'),
    have('R22', ('171305', '171420'), 'Bioethics : an anthology', 'Udo Schuklenk, Peter Singer (editors)', acc='042591', acc_src='stamp', conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; call R 724 .B56 2022 c.1; year prefix not visible'),  # #767
    have('R22', ('171425', '171512'), 'Countering Covid-19 : case studies in crisis response', 'Edilberto C. de Jesus, Manuel M. Dayrit, Ivyrose S. Baysic', note='cover + contents only'),  # #768
    have('R22', ('171517', '171631'), 'Classic case studies in psychology, Fourth edition', 'Geoff Rolls', acc='043010', acc_src='stamp'),  # #420
    have('R22', ('171644', '171810'), 'Adobe Creative Cloud all-in-one for dummies', 'Jennifer Smith, Christopher Smith', acc='042542', acc_src='stamp', conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; year prefix not visible'),  # #769
    have('R22', ('171837', '171852'), 'Web programming', 'Anju Gautam', acc='043365', acc_src='stamp'),  # #770
    have('R22', ('171902', '171939'), 'Illustrated handbook of data communication networks', 'Unknown Author', acc='043390', acc_src='stamp'),  # #771
    have('R22', ('171950', '172326'), 'Introduction to computer networking', 'Gerald Davies (Ed.)', note='cover + contents only'),  # #422
    have('R22', ('172606', '172743'), 'Operations Management', 'Cachon, Terwiesch', note='back + contents; copy number not visible (#495 has 00000261 and 22-035433)'),  # #495
    have('R22', ('172749', '172906'), 'Operations Management', 'Cachon, Terwiesch', acc='22-035433', acc_src='stamp'),  # #495
    have('R22', ('172910', '173010'), 'Operations and Supply Chain Management: The Core', 'F. Robert Jacobs & Richard B. Chase', acc='035444', acc_src='stamp'),  # #496
    have('R22', ('173400', '173528'), 'The Six Sigma Handbook', 'Thomas Pyzdek & Paul Keller', acc='035429', acc_src='stamp'),  # #576
    have('R22', ('173535', '173805'), 'Joy of Cooking', 'Irma S. Rombauer & Marion Rombauer Becker', note='stamp only partly legible (0349..) - #522 has 22-034917'),  # #522
    have('R22', ['173825', '173903', '173912', '173916', '174153'], 'Tokyo izakaya : delicious pub recipes from six popular Tokyo eateries', 'Unknown Author', acc='24-042484', acc_src='sticker + stamp', conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; call TX 724.5.J3 .T65 2022 c.1'),  # #773
    have('R22', ['174011', '174019', '174131'], 'The Korean table', 'Taekyung Chung, Debra Samuels', acc='042478', acc_src='stamp'),  # #774
    have('R22', ['174036', '174041', '174117'], 'The food of Malaysia', 'Unknown Author', acc='24-042474', acc_src='sticker + stamp', conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; call TX 724.5.M4 H88 2022 c.1; ISBN 9780804855747'),  # #775
    have('R22', ['174214', '174224'], 'The Asian hot pot cookbook : family-friendly one pot meals', 'Amy Kimoto-Kahn', acc='24-042472', acc_src='stamp', conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; ISBN 9784805317198'),  # #772
    have('R22', ['174246'], 'Pulutan! : Filipino bar bites, appetizers and street eats', 'Marvin Gapultos', acc='24-042460', acc_src='sticker', ph=PH_AUTHOR_SUBJ, conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; call TX 724.5.P5 G37 2018 c.1'),  # #776
    new('R22', ['174325', '174330', '174343'], 'Real Thai cooking : recipes and stories from a Thai food expert', 'Chawadee Nualkhair, Lauren Lulu Taylor; foreword by Chef McDang', acc='24-042464', acc_src='sticker', publisher=TUTTLE, year=2023, isbn='9780804855587', call='TX 724.5.T5 N83 2023', ph=FOREIGN, conf='high', note='back cover with sticker, cover and contents; no copyright page photographed'),

    # ------------------------------------------------------------ 3rd Row 1st Column / Alexis
    have('R3', ('IMG_0412', 'IMG_0416'), 'Cost accounting and control (Philippine edition)', 'Colin Drury', acc='039406', acc_src='stamp'),  # #730
    have('R3', ('IMG_0419', 'IMG_0458'), 'Fundamentals of Cost Accounting', 'William Lanen, Shannon Anderson, Michael Maher', note='covers + contents; back sticker BL-00000207 = c.1 (on record as 00000207)'),  # #487
    have('R3', ('IMG_0463', 'IMG_0489'), 'Finance: Applications & Theory', 'Cornett, Adair, Nofsinger', note='cover + contents only'),  # #488
    have('R3', ('IMG_0493', 'IMG_0513'), 'Artificial intelligence for asset management and investment : a strategic perspective', 'Al Naqvi', acc='042496', acc_src='stamp'),  # #731
    have('R3', ('IMG_0517', 'IMG_0523'), "Student's guide to writing college papers", 'Kate L. Turabian', note='cover + contents only'),  # #734
    have('R3', ('IMG_0525', 'IMG_0548'), 'A case study approach to educational leadership', 'Sharon D. Kruse, Julie A. Gray', note='cover + contents only'),  # #735
    have('R3', ('IMG_0551', 'IMG_0553'), '[Course module: teaching internship portfolio]', 'Ericson M. Reyes, John Amiel A. Rivera, Trixie Marie J. Sison; Greg Tabios Pawilen, coordinator', acc='24-040213', acc_src='stamp', ph=PH),  # #738

    # ------------------------------------------------------------ 3rd Row 1st Column / trunks  (a book's back cover with its sticker is often the LAST photo of the bundle before it)
    new('R3T', ('153002', '153043'), 'A course module for child development', 'Katherine E. del Rosario, Rufo Gil Z. Albor; Greg Tabios Pawilen, coordinator', acc='24-040373', acc_src='stamp', publisher=REX, ph=PH, conf='medium', note='cover, stamp and contents; no copyright page or call number photographed (TEACH series)'),
    have('R3T', ('153051', '153120'), 'A course module for the contemporary world', 'Botor, N. J. B.', acc='24-039874', acc_src='stamp', ph=PH),  # #435
    new('R3T', ('153128', '153222'), 'Made in Japan : stories of Japanese-Filipino children', 'Rey Ventura (editor)', acc='22-041153', acc_src='sticker + stamp', publisher=BUGHAW, year=2018, isbn='9789715508711', call='HV 875.58.P6 .M33 2018', ph=PH, conf='high'),
    have('R3T', ('153231', '153309'), 'Legal aspects in tourism and hospitality', 'Cabulay, Danny A.', acc='24-040922', acc_src='stamp', ph=PH),  # #436
    have('R3T', ('153325', '153347'), 'Legal aspects in tourism and hospitality', 'Cabulay, Danny A.', acc='24-040921', acc_src='stamp', ph=PH),  # #436
    have('R3T', ('153353', '153411'), 'Legal aspects in tourism and hospitality', 'Cabulay, Danny A.', acc='24-040920', acc_src='stamp', ph=PH),  # #436
    have('R3T', ('153418', '153421'), 'Legal aspects in tourism and hospitality', 'Cabulay, Danny A.', acc='24-040919', acc_src='stamp', ph=PH),  # #436
    new('R3T', ('153432', '153519'), 'The law on obligations and contracts', 'Hector S. de Leon, Hector M. de Leon, Jr.', acc='SJ-0002', acc_src='sticker + handwritten on the title page', publisher=REX, year=2014, edition='2014 revised edition', isbn='9789712368257', call='KPM 810 .D45 2014', ph=PH, conf='high'),
    new('R3T', ('153524', '153644'), 'Obligations and contracts : laws, principles and jurisprudence', 'Andrix D. Domingo', acc='24-039609', acc_src='stamp', publisher='Coaching for Results Publishing', edition='2023 edition', ph=PH, conf='medium', note="cover upside down; no ISBN or call number photographed; publisher from the series (same author's RFBT)"),
    new('R3T', ('154025', '154133'), 'Regulatory framework and legal issues in business. Part I', 'Andrix D. Domingo', acc='24-039699', acc_src='sticker + stamp', publisher='Coaching for Results Publishing', year=2021, edition='Second edition', isbn='9786218205031', call='KPM 856 .D66 2021 pt.1', ph=PH, conf='high'),
    new('R3T', ('154141', '154249'), 'Business laws and regulations', 'Rosalie dela Cruz-Cada', acc='24-039386', acc_src='stamp', publisher=REX, edition='First edition', ph=PH, conf='medium', note='cover upside down; no copyright page, ISBN or call number photographed'),
    new('R3T', ('154304', '154423'), 'Regulatory framework and legal issues in business. Part II', 'Andrix D. Domingo', acc='24-039634', acc_src='sticker + stamp', publisher='Coaching for Results Publishing', year=2023, isbn='9786218205055', call='KPM 856 .D66 2023 pt.2', ph=PH, conf='high'),
    new('R3T', ('154442', '154555'), 'Partnership, revised corporation, cooperative law : business laws and regulations : laws, principles, jurisprudence', 'Andrix D. Domingo', acc='24-039743', acc_src='sticker + stamp', publisher='Coaching for Results Publishing', year=2021, edition='Second edition', isbn='9786218205017', call='KPM 953.5 .D66 2021', ph=PH, conf='high'),
    new('R3T', ('154601', '154725'), 'The fundamentals of taxation', 'Hector S. de Leon, Hector M. de Leon, Jr.', acc='24-039506', acc_src='stamp', publisher=REX, ph=PH, conf='medium', note='no copyright page, ISBN or call number photographed'),
    new('R3T', ('154726', '154801'), 'Income taxation : laws, principles and application', 'Rex B. Banggawan', acc='24-039180', acc_src='stamp', edition='2023-2024 edition', ph=PH, conf='medium', note='publisher not photographed'),

    # ------------------------------------------------------------ 3rd Row 2nd Column
    new('R32', ['164510', '164559', '164722', '164732', '164814', '165846'], "Singapore cooking : fabulous recipes from Asia's food capital", 'Terry Tan, Christopher Tan; foreword by David Thompson', acc='24-042467', acc_src='sticker + stamp', publisher=TUTTLE, year=2021, isbn='9780804854504', call='TX 724.5 .T36 2021', ph=FOREIGN, conf='high'),
    new('R32', ['164832', '164848', '164857', '164919', '165930'], "The sushi lover's cookbook : easy to prepare sushi for every occasion", 'Yumi Umemura; photography by Noboru Murata', acc='24-042481', acc_src='sticker + stamp', publisher=TUTTLE, year=2022, isbn='9784805317327', call='TX 747 .U44 2022', ph=FOREIGN, conf='high'),
    have('R32', ('164936', '165437'), 'Professional Baking', 'Wayne Gisslen', acc='22-036102', acc_src='sticker'),  # #523
    new('R32', ['165451', '165505', '165528', '165558', '165625', '165655'], 'Asian salads : 72 inspired recipes from Vietnam, China, Korea, Thailand and India', 'Maki Watanabe', acc='24-042445', acc_src='sticker + stamp', publisher=TUTTLE, year=2019, isbn='9780804851039', call='TX 807 .W38 2019', ph=FOREIGN, conf='high'),
    new('R32', ('165950', '170105'), 'Asian noodles : 86 classic recipes from Vietnam, Thailand, China, Korea and Japan', 'Maki Watanabe', acc='24-042442', acc_src='stamp + sticker', publisher=TUTTLE, year=2019, isbn='9780804852166', call='TX 809.N65 W38 2019', ph=FOREIGN, conf='high'),
    new('R32', ('170118', '170505'), 'Cookery : intermediate', '3G E-Learning LLC', acc='24-042930', acc_src='stamp', publisher='3G E-Learning LLC', year=2019, edition='2nd edition', isbn='9781680948844', call='TX 820 .C66 2019', ph=FOREIGN, conf='high', note='with DVD; stamp year prefix not visible'),
    new('R32', ('170516', '170843'), 'Commercial cooking : advanced', '3G E-Learning LLC', acc='24-042927', acc_src='stamp', publisher='3G E-Learning LLC', year=2018, edition='2nd edition', isbn='9781680948837', call='TX 820 .C56 2018', ph=FOREIGN, conf='medium', note="with DVD; handwritten call number - 'C56' not certain"),
    have('R32', ('170852', '171401'), 'Professional Cooking', 'Wayne Gisslen', acc='036103', acc_src='stamp'),  # #524
    have('R32', ('171611', '171720'), 'Kitchen essentials and basic food preparation', 'Cornell, Daryl Ace V.', acc='24-041002', acc_src='stamp', ph=PH),  # #451
    have('R32', ('171726', '171841'), 'Kitchen essentials and basic food preparation', 'Cornell, Daryl Ace V.', acc='24-041001', acc_src='stamp', ph=PH),  # #451
    have('R32', ('171947', '172112'), 'Kitchen essentials and basic food preparation', 'Cornell, Daryl Ace V.', acc='24-040999', acc_src='stamp', ph=PH),  # #451
    have('R32', ('172117', '172151'), 'Kitchen essentials and basic food preparation', 'Cornell, Daryl Ace V.', acc='24-041000', acc_src='stamp', ph=PH),  # #451
    new('R32', ('172200', '172401'), "Gyoza : the ultimate dumpling cookbook : 50 recipes from Tokyo's gyoza king", 'Paradise Yamamoto; translated by Amelia Warren', acc='24-042453', acc_src='stamp + sticker', publisher=TUTTLE, year=2018, isbn='9784805314906', call='TX 836 .Y36 2018', ph=FOREIGN, conf='high'),
    have('R32', ['172413'], 'Hospitality in Asia', 'Kaye Chon', note='cover only'),  # #525
    have('R32', ('175049', '175225'), 'Managing Hospitality Organizations', 'Robert C. Ford & Michael C. Sturman', acc='034916', acc_src='stamp'),  # #502
    have('R32', ('175312', '175336'), 'Applied business tools and technologies in hotel and restaurant management (HRM)', 'Gonzalo, R.P.A.', acc='24-040581', acc_src='stamp', ph=PH),  # #457
    have('R32', ('175352', '175417'), 'Applied business tools and technologies in hotel and restaurant management (HRM)', 'Gonzalo, R.P.A.', acc='24-040580', acc_src='stamp', ph=PH, note="delivery label 24-04-0025 'c.3 of 4'"),  # #457
    have('R32', ('175426', '175503'), 'Applied business tools and technologies in hotel and restaurant management (HRM)', 'Gonzalo, R.P.A.', acc='24-040579', acc_src='stamp', ph=PH),  # #457
    have('R32', ('175505', '175531'), 'Restaurant Concepts, Management, and Operations', 'John R. Walker', acc='036104', acc_src='stamp'),  # #526
    have('R32', ('175544', '175653'), 'Fundamentals in lodging operations', 'Po, S.M.', acc='24-040619', acc_src='stamp', ph=PH),  # #473
    have('R32', ('175825', '175905'), 'A course module for personhood education : curriculum, pedagogy, and assessment', 'Bercando, M.A.V.', acc='24-040433', acc_src='stamp', ph=PH),  # #423

    # ------------------------------------------------------------ top shelves
    have('TOP', ('175925', '175950'), 'The 48 Laws of Power, Concise Edition', 'Robert Greene', acc='SJ-0001', acc_src='handwritten on the title page verso', conf='medium', note="FILL? catalogued copy has no accession number - this number may belong on it; call BD 438 .G74 2003 (catalog has 'SJ BD 438 .G74 2003')"),  # #794
    have('TOP', ('180046', '180130'), 'Positive psychology : theory, research and applications, Second edition', 'Ilona Boniwell, PhD and Aneta D. Tunariu, PhD', acc='043022', acc_src='stamp'),  # #402
    have('TOP', ('180150', '180214'), 'The field study in social psychology : how to conduct research outside of a laboratory setting?', 'Tomasz Grzyb and Dariusz Dolinski', acc='043016', acc_src='stamp'),  # #405
    have('TOP', ('180220', '180241'), 'A course Module For Child and Adolescent Learners and Learning Principles', 'Thelma r. Mingoa, Ernest Laureta Esmeralda', ph=PH, note='cover + contents only'),  # #795
    have('TOP', ('180246', '180334'), 'Social psychology of helping relations : solidarity and hierarchy', 'Arie Nadler', note='cover + back sticker BF 637.H4 N33 2020, barcode not legible'),  # #403
    have('TOP', ('180339', '180539'), 'Grief, bereavement and meaning making in older people : views from rural China', 'Haimin Pan', acc='043004', acc_src='stamp'),  # #404
    have('TOP', ('180557', '180622'), 'A course module for ethics', 'Oscar G. Bulaong Jr., Albert M. Lagliva, Michael Ner E. Mariano, Mark Joseph T. Calano, Jesus Deogracias Z. Principe; Greg Tabios Pawilen, coordinator', acc='24-039834', acc_src='stamp', ph=PH, conf='medium', note='FILL? catalogued copy has no accession number - this number may belong on it; call BJ 1031 .B85 2021 c.1 (handwritten, partly legible)'),  # #778
    have('TOP', ('180636', '180755'), 'Archives in the Digital Age', 'Abderrazak Mkadmi', acc='042572', acc_src='stamp'),  # #796
    have('TOP', ('180809', '180904'), 'Readings in Philippine history', 'Horacio de la Costa, S.J.', ph=PH, note='cover + pages only'),  # #780
    have('TOP', ('180909', '181000'), 'Philippines Is Not a Small Country', 'Gideon Lasco', acc='041103', acc_src='stamp', ph=PH),  # #747
    have('TOP', ('181006', '181051'), 'The Promise of The Foreign', 'Vicente L. Rafael', acc='22-041143', acc_src='sticker', ph=PH_AUTHOR_SUBJ),  # #748
    have('TOP', ('181055', '181135'), 'What Kapitan Tiago Served and Padre Damaso Ate', 'Jose Victor Z. Torres', acc='22-041048', acc_src='stamp', ph=PH, conf='low', note='#749 has c.1 041093 and a c.2 without number; this stamp 041048 is not on record, but the handwritten call number on this copy says DS 675.8.R5 .T67 2021 c.1 - fill c.2, or a 3rd copy?'),  # #749
    have('TOP', ('181155', '181300'), 'Jose Rizal : liberalismo at ang balintuna ng kolonyalidad', 'Lisandro E. Claudio; isinalin ni Jan Mikael dL. Co', acc='041118', acc_src='stamp', ph=PH, note='delivery label 24-PB-063; the #781 call-number swap is left alone'),  # #781
    have('TOP', ('181305', '181546'), 'A Course Module for Jose Rizal: Lie and Works', 'Rodel B. Ponferrada, DMT, Angelli Marie M. Antoni, LPT, Sarah G. Cajipo, MAEd, MRD, Alenette O. Agner, Aliza C. Morallos, LPT, Daisy Joy A. Negado, LPT', acc='24-039914', acc_src='stamp + sticker', ph=PH, note='sticker DS 675.8R7 .P66 2023 c.1 - the catalogued copy has no call number (not changed)'),  # #797
    have('TOP', ('181552', '181709'), 'Children of the postcolony : Filipino intellectuals and decolonization, 1946-1972', 'Charlie Samuya Veric', ph=PH, note='cover + contents only'),  # #783
    have('TOP', ('181723', '181738'), 'American Imperial Pastoral', 'Rebecca Tinio McKenna', acc='041133', acc_src='stamp', ph=PH_AUTHOR_SUBJ, note="handwritten call DS 689 .B2 M35 2019 c.1 - catalog has 'E-F' (not changed)"),  # #744
    have('TOP', ('181745', '181808'), 'Manila, City of Islands', 'Edwin Wise, Ateneo de Manila University Press Staff', ph=PH, note='cover + contents only'),  # #745
]

# Photos looked at and deliberately left out of every group
SKIPPED = {
    "AL:IMG_0": "Alexis: thesis-directory pages and bound PUP theses/capstones - theses are not catalogued from this batch",
    "TR:IMG_2026": "Trunks/1 (18 photos): thesis pages, a bound thesis, a staff photo, printed accession lists - listed separately",
    "G22:142055": "text page, no cover",
    "G22:145853": "contents pages of an unidentified book - no cover", "G22:145858": "", "G22:150004": "", "G22:150019": "",
    "G22:150026": "",
    "A1:IMG_0183": "contents page of a tourism module, no cover",
    "A1:IMG_0201": "text pages - no cover or stamp", "A1:IMG_0203": "", "A1:IMG_0222": "", "A1:IMG_0229": "",
    "A1:IMG_0389": "contents pages (Strategic management / Corporate cybersecurity, both catalogued in batch 3)",
    "A1:IMG_0391": "", "A1:IMG_0392": "", "A1:IMG_0403": "", "A1:IMG_0404": "", "A1:IMG_0405": "", "A1:IMG_0409": "",
    "B11:IMG_4379": "text page, no cover", "B11:IMG_4391": "contents page, no cover",
    "A2:IMG_0696": "text page, no cover", "A2:IMG_0702": "text pages, no cover", "A2:IMG_0703": "", "A2:IMG_0708": "",
    "A2:IMG_0739": "contents pages, no cover", "A2:IMG_0740": "",
    "R2:143224": "Millan / Bandolin accounting books (SJ-0009, SJ-0014, SJ-0015 ...) - catalogued in batch 3, copies on record",
    "R2:1434": "", "R2:1435": "", "R2:1436": "", "R2:1437": "", "R2:1439": "", "R2:1441": "", "R2:1442": "", "R2:1444": "",
    "R2:1446": "", "R2:1449": "", "R2:1450": "", "R2:1451": "", "R2:1452": "", "R2:1453": "", "R2:1456": "", "R2:1503": "", "R2:1505": "",
    "R2:1506": "", "R2:1508": "", "R2:1509": "", "R2:1510": "", "R2:1511": "", "R2:1512": "", "R2:1513": "", "R2:1514": "",
    "R22:165443": "text page, no cover",
    "R22:172334": "Taste the World back covers + stamp pages (Corn, Rice, Tomato, Garlic, Sugar, Chocolate) - copies on record; "
                  "see findings: Corn sticker BL-00000093 vs catalog '0000009'",
    "R22:172339": "", "R22:172345": "", "R22:172411": "", "R22:172437": "", "R22:172442": "", "R22:172446": "",
    "R22:172458": "", "R22:172504": "", "R22:172507": "", "R22:172532": "",
    "R3T:152950": "text page, no cover",
    "R32:175821": "photo of a room - not a book",
}

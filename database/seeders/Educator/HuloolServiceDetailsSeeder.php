<?php

namespace Database\Seeders\Educator;

use Domain\AppBase\Models\Edu\Service;
use App\Support\Enum\StatusEnum;
use Illuminate\Database\Seeder;

class HuloolServiceDetailsSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->services() as $data) {
            $service = Service::query()
                ->where('name->ar', $data['name'])
                ->first();

            if (! $service) {
                $service = new Service([
                    'name' => ['ar' => $data['name'], 'en' => $data['name_en']],
                    'description' => $data['description'],
                    'status' => StatusEnum::ACTIVE,
                ]);
            }

            $updates = [];
            foreach (['scope_of_work', 'duration'] as $field) {
                $updates[$field] = $this->fillMissingTranslations(
                    $data[$field],
                    $service->getTranslations($field)
                );
            }

            foreach ([
                'deliverables',
                'exclusions',
                'requirements',
                'benefits',
                'suitable_for',
                'process_steps',
            ] as $field) {
                $updates[$field] = $this->fillMissingLists(
                    $data[$field],
                    $service->{$field} ?? []
                );
            }

            if (empty($service->pricing_mode)) {
                $updates['pricing_mode'] = 'quote';
            }

            $service->fill($updates)->save();
        }
    }

    private function fillMissingTranslations(array $defaults, array $current): array
    {
        foreach ($defaults as $locale => $value) {
            if (! isset($current[$locale]) || trim((string) $current[$locale]) === '') {
                $current[$locale] = $value;
            }
        }

        return $current;
    }

    private function fillMissingLists(array $defaults, array $current): array
    {
        foreach ($defaults as $locale => $items) {
            if (empty($current[$locale])) {
                $current[$locale] = $items;
            }
        }

        return $current;
    }

    private function services(): array
    {
        return [
            [
                'name' => 'إعداد البحوث الأكاديمية',
                'name_en' => 'Academic Research Preparation',
                'description' => [
                    'ar' => 'مساعدة الطلاب في إعداد البحوث الأكاديمية بجودة عالية وفقًا لمعايير الجامعات.',
                    'en' => 'Helping students prepare high-quality academic research according to university standards.',
                ],
                'scope_of_work' => [
                    'ar' => implode("\n", [
                        'تحديد موضوع البحث وصياغة السؤال والأهداف بالتعاون مع الطالب.',
                        'إعداد مخطط أولي للبحث واقتراح منهجية ومصادر مناسبة.',
                        'مراجعة مسودة الطالب وتقديم ملاحظات لتحسين التنظيم والتوثيق.',
                    ]),
                    'en' => implode("\n", [
                        'Refine the research topic, question, and objectives with the student.',
                        'Prepare a research outline and suggest a suitable methodology and sources.',
                        'Review the student’s draft and provide feedback on structure and citations.',
                    ]),
                ],
                'deliverables' => [
                    'ar' => ['مخطط بحث وأهداف واضحة.', 'ملاحظات منهجية على المسودة المقدمة.', 'قائمة تحسينات ومراجع مقترحة عند الحاجة.'],
                    'en' => ['A research outline with clear objectives.', 'Methodology feedback on the submitted draft.', 'A list of suggested improvements and references when needed.'],
                ],
                'exclusions' => [
                    'ar' => ['كتابة بحث كامل ليقدمه الطالب على أنه من إنجازه.', 'اختلاق بيانات أو مراجع أو نتائج.'],
                    'en' => ['Writing a complete assessed paper for submission as the student’s own work.', 'Fabricating data, references, or findings.'],
                ],
                'requirements' => [
                    'ar' => ['موضوع البحث وتعليمات الجامعة أو المقرر.', 'المسودة والمواد التي أعدها الطالب إن وجدت.', 'الموعد النهائي ومتطلبات التوثيق.'],
                    'en' => ['The topic and university or course guidelines.', 'The student’s draft and materials, if available.', 'The deadline and citation requirements.'],
                ],
                'benefits' => [
                    'ar' => ['تنظيم فكرة البحث وأهدافه.', 'فهم أوضح للمنهجية ومتطلبات التوثيق.', 'ملاحظات عملية تساعد الطالب على تطوير عمله.'],
                    'en' => ['A more focused research question and structure.', 'Clearer understanding of methodology and citation requirements.', 'Practical feedback to help the student improve their work.'],
                ],
                'suitable_for' => [
                    'ar' => ['الطلاب الذين يحتاجون إلى تنظيم فكرة أو خطة بحث.', 'من يرغب في مراجعة مسودة قبل تسليمها.'],
                    'en' => ['Students who need help organizing a research idea or plan.', 'Students seeking feedback on a draft before submission.'],
                ],
                'process_steps' => [
                    'ar' => ['استلام التعليمات والمواد المتاحة.', 'مراجعة الاحتياج وتحديد نطاق الدعم.', 'تقديم المخطط أو الملاحظات المتفق عليها.', 'مناقشة الملاحظات والإجابة عن الاستفسارات.'],
                    'en' => ['Review the instructions and available materials.', 'Confirm the support needed and agree on its scope.', 'Provide the agreed outline or feedback.', 'Discuss the feedback and answer questions.'],
                ],
                'duration' => [
                    'ar' => 'تحدد بعد مراجعة نطاق البحث والمواد والموعد المطلوب.',
                    'en' => 'Confirmed after reviewing the research scope, materials, and requested deadline.',
                ],
            ],
            [
                'name' => 'حل الواجبات والتكاليف',
                'name_en' => 'Solving Assignments',
                'description' => [
                    'ar' => 'تقديم المساعدة في حل الواجبات والتكاليف الأكاديمية بدقة وكفاءة.',
                    'en' => 'Providing assistance in solving assignments and academic tasks accurately and efficiently.',
                ],
                'scope_of_work' => [
                    'ar' => implode("\n", [
                        'شرح المفاهيم والخطوات اللازمة لفهم موضوع التكليف.',
                        'حل أمثلة تدريبية مشابهة وتوضيح طريقة التفكير فيها.',
                        'مراجعة محاولة الطالب وشرح مواضع التحسين.',
                    ]),
                    'en' => implode("\n", [
                        'Explain concepts and steps needed to understand the assignment topic.',
                        'Work through similar practice examples and explain the reasoning.',
                        'Review the student’s attempt and explain areas for improvement.',
                    ]),
                ],
                'deliverables' => [
                    'ar' => ['شرح للمفاهيم المرتبطة بالتكليف.', 'مثال تدريبي محلول مع توضيح الخطوات.', 'ملاحظات على محاولة الطالب.'],
                    'en' => ['Explanations of the relevant concepts.', 'A worked practice example with steps explained.', 'Feedback on the student’s attempt.'],
                ],
                'exclusions' => [
                    'ar' => ['إنجاز أو تسليم تقييم مُدرج للطالب بدلًا عنه.', 'حل الاختبارات أو تجاوز تعليمات النزاهة الأكاديمية.'],
                    'en' => ['Completing or submitting graded work on the student’s behalf.', 'Taking exams or bypassing academic-integrity rules.'],
                ],
                'requirements' => [
                    'ar' => ['نص السؤال وتعليمات المقرر.', 'المحاضرات أو المراجع المعتمدة.', 'محاولة الطالب وأجزاء السؤال التي يواجه صعوبة فيها.'],
                    'en' => ['The question and course instructions.', 'Relevant lectures or approved references.', 'The student’s attempt and the parts they find difficult.'],
                ],
                'benefits' => [
                    'ar' => ['فهم طريقة الحل بدلًا من الاكتفاء بالإجابة.', 'تحديد نقاط التعثر ومراجعتها.', 'تنمية مهارات تطبيق المفاهيم على مسائل مشابهة.'],
                    'en' => ['Understand the method rather than just receiving an answer.', 'Identify and review areas of difficulty.', 'Build skills for applying concepts to similar problems.'],
                ],
                'suitable_for' => [
                    'ar' => ['الطلاب الراغبون في شرح موضوع أو مهارة دراسية.', 'من يحتاج إلى مراجعة محاولته قبل إكمال التكليف.'],
                    'en' => ['Students seeking help understanding a course topic or skill.', 'Students who want feedback on an attempt before completing their work.'],
                ],
                'process_steps' => [
                    'ar' => ['إرسال السؤال والتعليمات والمواد المرتبطة به.', 'تحديد المفاهيم أو الخطوات غير الواضحة.', 'شرح المفاهيم وتقديم مثال تدريبي مناسب.', 'مراجعة فهم الطالب والإجابة عن الأسئلة.'],
                    'en' => ['Share the question, instructions, and relevant materials.', 'Identify unclear concepts or steps.', 'Explain the concepts and provide a suitable practice example.', 'Check understanding and answer follow-up questions.'],
                ],
                'duration' => [
                    'ar' => 'تحدد بحسب عدد الأسئلة ومستوى التفصيل المطلوب.',
                    'en' => 'Depends on the number of questions and level of support requested.',
                ],
            ],
            [
                'name' => 'مشاريع التخرج والرسائل',
                'name_en' => 'Graduation Projects & Theses',
                'description' => [
                    'ar' => 'تقديم الإرشاد والدعم في إعداد مشاريع التخرج والرسائل العلمية باحترافية.',
                    'en' => 'Guidance and support for preparing graduation projects and theses professionally.',
                ],
                'scope_of_work' => [
                    'ar' => implode("\n", [
                        'مناقشة فكرة المشروع أو الرسالة وتحديد نطاق قابل للتنفيذ.',
                        'تقديم إرشاد حول المنهجية وخطة العمل ومصادر المعلومات.',
                        'مراجعة أجزاء يكتبها الطالب وتقديم ملاحظات تطويرية.',
                    ]),
                    'en' => implode("\n", [
                        'Discuss the project or thesis idea and define a feasible scope.',
                        'Provide guidance on methodology, work planning, and information sources.',
                        'Review student-authored sections and provide improvement feedback.',
                    ]),
                ],
                'deliverables' => [
                    'ar' => ['مقترح أولي لنطاق المشروع ومراحله.', 'إرشادات منهجية وخطة عمل.', 'ملاحظات على المسودات أو العرض المقدم.'],
                    'en' => ['An initial project scope and milestone outline.', 'Methodology guidance and a work plan.', 'Feedback on submitted drafts or presentations.'],
                ],
                'exclusions' => [
                    'ar' => ['كتابة المشروع أو الرسالة كاملة نيابة عن الطالب.', 'جمع بيانات غير حقيقية أو ضمان اعتماد المشروع أو نتيجته.'],
                    'en' => ['Writing the entire project or thesis on the student’s behalf.', 'Creating false data or guaranteeing approval or outcomes.'],
                ],
                'requirements' => [
                    'ar' => ['موضوع المشروع ومتطلبات القسم أو المشرف.', 'المقترح أو المسودات والبيانات المتاحة.', 'الجدول الزمني والمرحلة الحالية للمشروع.'],
                    'en' => ['The topic and department or supervisor requirements.', 'The proposal, drafts, and available data.', 'The timeline and current project stage.'],
                ],
                'benefits' => [
                    'ar' => ['تحويل الفكرة إلى خطة عمل أوضح.', 'فهم أفضل للمنهجية والمراحل المطلوبة.', 'الحصول على ملاحظات تساعد على تطوير عمل الطالب.'],
                    'en' => ['Turn an idea into a clearer work plan.', 'Better understand the methodology and project stages.', 'Receive feedback that supports the student’s own work.'],
                ],
                'suitable_for' => [
                    'ar' => ['طلاب مشاريع التخرج والبحوث الممتدة.', 'من يحتاج إلى إرشاد في التخطيط أو مراجعة مسودة.'],
                    'en' => ['Students working on capstone projects or extended research.', 'Students seeking planning guidance or draft feedback.'],
                ],
                'process_steps' => [
                    'ar' => ['مراجعة فكرة المشروع ومتطلباته.', 'تحديد المرحلة ونوع الإرشاد المطلوب.', 'الاتفاق على نطاق ومخرجات الدعم.', 'تقديم الإرشاد ومناقشة الملاحظات مع الطالب.'],
                    'en' => ['Review the project idea and its requirements.', 'Identify the current stage and guidance needed.', 'Agree on the support scope and deliverables.', 'Provide guidance and discuss feedback with the student.'],
                ],
                'duration' => [
                    'ar' => 'تحدد لكل مرحلة بعد مراجعة حجم المشروع والمواد المتاحة.',
                    'en' => 'Agreed per stage after reviewing the project size and available materials.',
                ],
            ],
            [
                'name' => 'إعداد العروض التقديمية',
                'name_en' => 'Presentation Preparation',
                'description' => [
                    'ar' => 'مساعدة الطلاب في إعداد عروض تقديمية أكاديمية احترافية باستخدام أحدث الأدوات.',
                    'en' => 'Assisting students in preparing professional academic presentations using modern tools.',
                ],
                'scope_of_work' => [
                    'ar' => implode("\n", [
                        'ترتيب الأفكار والمواد التي يقدمها العميل في تسلسل واضح.',
                        'اقتراح هيكل الشرائح وتنسيقها بصريًا بما يناسب الجمهور.',
                        'مراجعة العرض وإضافة ملاحظات تساعد على تقديمه.',
                    ]),
                    'en' => implode("\n", [
                        'Organize client-provided ideas and materials into a clear sequence.',
                        'Suggest a slide structure and visual layout for the intended audience.',
                        'Review the presentation and add notes to support delivery.',
                    ]),
                ],
                'deliverables' => [
                    'ar' => ['هيكل مقترح للعرض.', 'ملف شرائح قابل للتعديل وفق النطاق المتفق عليه.', 'ملاحظات أو إرشادات للتقديم عند طلبها.'],
                    'en' => ['A proposed presentation outline.', 'An editable slide deck within the agreed scope.', 'Speaker notes or delivery guidance when requested.'],
                ],
                'exclusions' => [
                    'ar' => ['إضافة معلومات أو نتائج غير موثقة.', 'تقديم العرض أو تمثيل الطالب أمام الجهة المستفيدة.'],
                    'en' => ['Adding unsupported information or findings.', 'Presenting or representing the student before the intended audience.'],
                ],
                'requirements' => [
                    'ar' => ['موضوع العرض والجمهور والمدة المحددة.', 'المحتوى والمراجع والهوية البصرية إن وجدت.', 'صيغة الملف والموعد المطلوب.'],
                    'en' => ['The topic, audience, and allotted presentation time.', 'Content, references, and any available visual identity.', 'Required file format and deadline.'],
                ],
                'benefits' => [
                    'ar' => ['عرض الأفكار بتسلسل أسهل للمتابعة.', 'تحسين وضوح الشرائح واتساقها.', 'توفير وقت إعداد العرض ومراجعته.'],
                    'en' => ['Present ideas in an easier-to-follow sequence.', 'Improve slide clarity and consistency.', 'Save time preparing and reviewing the deck.'],
                ],
                'suitable_for' => [
                    'ar' => ['الطلاب الذين يستعدون لعرض مقرر أو مشروع.', 'من يحتاج إلى تنظيم محتواه وتحسين تصميم الشرائح.'],
                    'en' => ['Students preparing a course or project presentation.', 'Anyone needing help organizing content and improving slide design.'],
                ],
                'process_steps' => [
                    'ar' => ['استلام المحتوى وتعليمات العرض.', 'تحديد الهيكل والأسلوب المناسبين.', 'إعداد الشرائح ومراجعتها مع العميل.', 'تسليم الملف والملاحظات المتفق عليها.'],
                    'en' => ['Receive the content and presentation requirements.', 'Agree on a suitable structure and style.', 'Prepare the slides and review them with the client.', 'Deliver the file and agreed notes.'],
                ],
                'duration' => [
                    'ar' => 'تحدد بحسب عدد الشرائح وحجم المحتوى والتعديلات المطلوبة.',
                    'en' => 'Depends on slide count, content volume, and requested revisions.',
                ],
            ],
            [
                'name' => 'خدمات الترجمة',
                'name_en' => 'Translation Services',
                'description' => [
                    'ar' => 'تقديم خدمات الترجمة الأكاديمية للأبحاث والوثائق العلمية بدقة عالية.',
                    'en' => 'Providing academic translation services for research papers and scientific documents.',
                ],
                'scope_of_work' => [
                    'ar' => implode("\n", [
                        'ترجمة النص المقدم إلى اللغة المتفق عليها مع مراعاة السياق.',
                        'الحفاظ على المصطلحات الأكاديمية وتناسقها قدر الإمكان.',
                        'مراجعة الترجمة لغويًا ومطابقتها مع النص الأصلي.',
                    ]),
                    'en' => implode("\n", [
                        'Translate the supplied text into the agreed language with attention to context.',
                        'Maintain academic terminology and consistency where possible.',
                        'Proofread the translation against the source text.',
                    ]),
                ],
                'deliverables' => [
                    'ar' => ['نسخة مترجمة قابلة للتحرير.', 'توحيد المصطلحات الأساسية المتفق عليها.', 'مراجعة لغوية ضمن نطاق العمل.'],
                    'en' => ['An editable translated document.', 'Consistent use of agreed key terminology.', 'Proofreading within the agreed scope.'],
                ],
                'exclusions' => [
                    'ar' => ['الترجمة المعتمدة أو المحلفة ما لم يُتفق عليها صراحة.', 'ضمان قبول الترجمة لدى جهة أو مجلة بعينها.'],
                    'en' => ['Certified or sworn translation unless explicitly agreed.', 'Guaranteeing acceptance by a specific institution or journal.'],
                ],
                'requirements' => [
                    'ar' => ['النص الأصلي كاملًا وبجودة مقروءة.', 'تحديد اللغة المستهدفة والجمهور والغرض.', 'توضيح المصطلحات أو التنسيق المطلوب.'],
                    'en' => ['The complete source text in readable quality.', 'The target language, audience, and purpose.', 'Any required terminology or formatting.'],
                ],
                'benefits' => [
                    'ar' => ['نقل المعنى مع مراعاة سياق النص.', 'تحسين وضوح اللغة واتساق المصطلحات.', 'استلام ملف منظم يسهل مراجعته.'],
                    'en' => ['Convey meaning with attention to context.', 'Improve clarity and terminology consistency.', 'Receive an organized document that is easy to review.'],
                ],
                'suitable_for' => [
                    'ar' => ['الأبحاث والمواد الأكاديمية والوثائق غير المعتمدة.', 'من يحتاج إلى ترجمة أو مراجعة لغوية لنصه.'],
                    'en' => ['Academic papers, materials, and non-certified documents.', 'Anyone needing translation or language review of their text.'],
                ],
                'process_steps' => [
                    'ar' => ['استلام النص وتحديد اللغات والموعد.', 'تقييم حجم النص والمصطلحات والتنسيق.', 'تنفيذ الترجمة والمراجعة.', 'تسليم الملف ومراجعة الملاحظات المتفق عليها.'],
                    'en' => ['Receive the text and confirm languages and deadline.', 'Assess length, terminology, and formatting.', 'Translate and proofread the text.', 'Deliver the file and address agreed feedback.'],
                ],
                'duration' => [
                    'ar' => 'تحدد بحسب عدد الكلمات واللغة والتنسيق المطلوب.',
                    'en' => 'Depends on word count, language pair, and requested formatting.',
                ],
            ],
            [
                'name' => 'التدريس الخصوصي',
                'name_en' => 'Private Tutoring',
                'description' => [
                    'ar' => 'تقديم جلسات تدريس خصوصي أكاديمية مصممة لتلبية احتياجات الطلاب.',
                    'en' => 'Offering private academic tutoring sessions tailored to student needs.',
                ],
                'scope_of_work' => [
                    'ar' => implode("\n", [
                        'تحديد مستوى الطالب وأهدافه والموضوعات التي تحتاج إلى دعم.',
                        'شرح المفاهيم باستخدام أمثلة وتمارين تدريبية مناسبة.',
                        'متابعة الفهم والإجابة عن الأسئلة خلال الجلسة.',
                    ]),
                    'en' => implode("\n", [
                        'Identify the student’s level, goals, and topics needing support.',
                        'Explain concepts using suitable examples and practice exercises.',
                        'Check understanding and answer questions during the session.',
                    ]),
                ],
                'deliverables' => [
                    'ar' => ['جلسة تعليمية فردية أو حسب الاتفاق.', 'ملخص للموضوع أو تمارين تدريبية عند الاتفاق.', 'توصيات للخطوات التالية في التعلم.'],
                    'en' => ['An individual learning session or as otherwise agreed.', 'A topic summary or practice exercises when agreed.', 'Recommended next steps for learning.'],
                ],
                'exclusions' => [
                    'ar' => ['إكمال الاختبارات أو التقييمات بدلًا عن الطالب.', 'ضمان درجة أو نتيجة أكاديمية محددة.'],
                    'en' => ['Taking tests or completing assessments for the student.', 'Guaranteeing a particular grade or academic outcome.'],
                ],
                'requirements' => [
                    'ar' => ['المادة والمستوى الدراسي والموضوع المطلوب.', 'الأهداف والأسئلة أو التمارين التي يرغب الطالب بمراجعتها.', 'الأوقات المناسبة وطريقة عقد الجلسة.'],
                    'en' => ['The subject, study level, and requested topic.', 'Learning goals and questions or exercises to review.', 'Suitable times and preferred session format.'],
                ],
                'benefits' => [
                    'ar' => ['شرح يتناسب مع مستوى الطالب واحتياجه.', 'فرصة للتدرب وطرح الأسئلة مباشرة.', 'خطة أوضح لمراجعة الموضوعات الصعبة.'],
                    'en' => ['Explanations tailored to the student’s level and needs.', 'Opportunity to practice and ask questions directly.', 'A clearer plan for reviewing difficult topics.'],
                ],
                'suitable_for' => [
                    'ar' => ['الطلاب الذين يحتاجون إلى دعم في مادة أو مفهوم محدد.', 'من يرغب في مراجعة منظمة قبل اختبار أو مشروع.'],
                    'en' => ['Students needing support with a subject or specific concept.', 'Students seeking structured review before an exam or project.'],
                ],
                'process_steps' => [
                    'ar' => ['تحديد المستوى والهدف التعليمي.', 'اختيار الموضوع والوقت وطريقة الجلسة.', 'شرح المفاهيم والتدرب عليها.', 'مراجعة الفهم وتحديد الخطوة التالية.'],
                    'en' => ['Identify the student’s level and learning goal.', 'Choose the topic, time, and session format.', 'Explain and practice the concepts.', 'Review understanding and agree on next steps.'],
                ],
                'duration' => [
                    'ar' => 'تحدد مدة الجلسة وعددها عند الاتفاق على الخطة.',
                    'en' => 'Session length and number are agreed as part of the learning plan.',
                ],
            ],
            [
                'name' => 'الاستشارات الأكاديمية',
                'name_en' => 'Academic Consultation',
                'description' => [
                    'ar' => 'تقديم الاستشارات الأكاديمية والإرشادات لتحسين نتائج الأبحاث والدراسات.',
                    'en' => 'Providing academic consultation and guidance to improve research and study outcomes.',
                ],
                'scope_of_work' => [
                    'ar' => implode("\n", [
                        'مناقشة التحدي أو الهدف الأكاديمي الذي يقدمه العميل.',
                        'مراجعة الخطة أو المستندات ذات الصلة ضمن النطاق المتفق عليه.',
                        'تقديم خيارات وتوصيات عملية تساعد العميل على اتخاذ قراره.',
                    ]),
                    'en' => implode("\n", [
                        'Discuss the academic question or goal shared by the client.',
                        'Review the relevant plan or documents within the agreed scope.',
                        'Provide practical options and recommendations to inform the client’s decisions.',
                    ]),
                ],
                'deliverables' => [
                    'ar' => ['جلسة استشارية أو مراجعة مكتوبة حسب الاتفاق.', 'ملخص للملاحظات والتوصيات.', 'خطوات مقترحة للمتابعة.'],
                    'en' => ['A consultation session or written review, as agreed.', 'A summary of observations and recommendations.', 'Suggested follow-up steps.'],
                ],
                'exclusions' => [
                    'ar' => ['اتخاذ القرار الأكاديمي نيابة عن العميل.', 'ضمان قبول أو اعتماد من جامعة أو جهة أخرى.'],
                    'en' => ['Making academic decisions on the client’s behalf.', 'Guaranteeing approval or acceptance by a university or other institution.'],
                ],
                'requirements' => [
                    'ar' => ['شرح واضح للهدف أو التحدي.', 'المستندات أو التعليمات المرتبطة بالاستشارة.', 'الأسئلة التي يرغب العميل في مناقشتها.'],
                    'en' => ['A clear description of the goal or challenge.', 'Documents or instructions related to the consultation.', 'Questions the client would like to discuss.'],
                ],
                'benefits' => [
                    'ar' => ['رؤية منظمة للخيارات المتاحة.', 'ملاحظات مخصصة للمواد المقدمة.', 'خطوات عملية تساعد على التخطيط للمرحلة التالية.'],
                    'en' => ['A structured view of available options.', 'Feedback tailored to the supplied materials.', 'Practical steps for planning the next stage.'],
                ],
                'suitable_for' => [
                    'ar' => ['من يحتاج إلى رأي إرشادي حول خطة أو قرار أكاديمي.', 'الطلاب الذين يرغبون في مراجعة مقترح أو مسار دراسي.'],
                    'en' => ['Anyone seeking guidance on an academic plan or decision.', 'Students wanting a review of a proposal or study path.'],
                ],
                'process_steps' => [
                    'ar' => ['إرسال الهدف والأسئلة والمستندات ذات الصلة.', 'مراجعة الاحتياج وتحديد نطاق الاستشارة.', 'عقد الجلسة أو إعداد الملاحظات المتفق عليها.', 'تسليم التوصيات ومناقشة الاستفسارات.'],
                    'en' => ['Share the goal, questions, and relevant documents.', 'Review the need and confirm the consultation scope.', 'Hold the session or prepare the agreed review.', 'Provide recommendations and discuss questions.'],
                ],
                'duration' => [
                    'ar' => 'تحدد بحسب موضوع الاستشارة والمواد المطلوب مراجعتها.',
                    'en' => 'Depends on the consultation topic and materials to be reviewed.',
                ],
            ],
            [
                'name' => 'مراجعة الأكواد البرمجية',
                'name_en' => 'Code Review',
                'description' => [
                    'ar' => 'مساعدة الطلاب في مراجعة وتحسين الأكواد البرمجية للحصول على أداء أفضل.',
                    'en' => 'Helping students review and improve their programming code for better performance.',
                ],
                'scope_of_work' => [
                    'ar' => implode("\n", [
                        'مراجعة الملفات أو المقاطع البرمجية التي يحددها العميل.',
                        'توضيح الأخطاء المحتملة ومشكلات القراءة أو التنظيم.',
                        'شرح فرص التحسين واقتراح خطوات يستطيع الطالب تطبيقها.',
                    ]),
                    'en' => implode("\n", [
                        'Review the files or code sections identified by the client.',
                        'Explain potential bugs and readability or organization issues.',
                        'Suggest improvements and steps the student can apply.',
                    ]),
                ],
                'deliverables' => [
                    'ar' => ['ملاحظات مراجعة مرتبة حسب الأولوية.', 'شرح للمشكلات المكتشفة وأثرها المحتمل.', 'اقتراحات تحسين أو أمثلة محدودة عند الحاجة.'],
                    'en' => ['Review comments prioritized by importance.', 'Explanations of identified issues and their potential impact.', 'Improvement suggestions or limited examples when useful.'],
                ],
                'exclusions' => [
                    'ar' => ['تنفيذ مشروع دراسي كامل أو إعادة كتابته نيابة عن الطالب.', 'ضمان خلو النظام من جميع الأخطاء أو تشغيله في كل بيئة.'],
                    'en' => ['Building or rewriting a complete assessed project on the student’s behalf.', 'Guaranteeing that software is entirely defect-free or works in every environment.'],
                ],
                'requirements' => [
                    'ar' => ['الملفات أو المستودع والأجزاء المطلوب مراجعتها.', 'لغة البرمجة وإصدارات الأدوات وطريقة التشغيل.', 'وصف المشكلة ورسائل الخطأ والقيود الأكاديمية ذات الصلة.'],
                    'en' => ['The files or repository and areas to review.', 'Programming language, tool versions, and run instructions.', 'Issue description, error messages, and relevant course rules.'],
                ],
                'benefits' => [
                    'ar' => ['فهم أوضح لمواضع الخلل وأسبابها.', 'تحسين قابلية القراءة وتنظيم الشيفرة.', 'تعلم أساليب عملية لمراجعة الشيفرة واختبارها.'],
                    'en' => ['Better understand issues and their causes.', 'Improve code readability and organization.', 'Learn practical approaches to reviewing and testing code.'],
                ],
                'suitable_for' => [
                    'ar' => ['الطلاب الذين يريدون ملاحظات تعليمية على شيفرتهم.', 'من يواجه خطأ أو يرغب في تحسين جودة مشروعه.'],
                    'en' => ['Students seeking educational feedback on their code.', 'Anyone facing an issue or looking to improve project quality.'],
                ],
                'process_steps' => [
                    'ar' => ['استلام الملفات ووصف المشكلة وطريقة التشغيل.', 'تحديد نطاق الملفات ومستوى المراجعة.', 'تحليل الشيفرة وإعداد الملاحظات.', 'شرح النتائج والإجابة عن أسئلة المتابعة.'],
                    'en' => ['Receive the files, issue description, and run instructions.', 'Confirm the files and level of review.', 'Review the code and prepare findings.', 'Explain the findings and answer follow-up questions.'],
                ],
                'duration' => [
                    'ar' => 'تحدد بحسب حجم الشيفرة وتعقيد المشكلة ونطاق المراجعة.',
                    'en' => 'Depends on code size, issue complexity, and review scope.',
                ],
            ],
        ];
    }
}

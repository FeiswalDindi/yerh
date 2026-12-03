import { isK12School } from '../../../services/laravel-identity-repository';
import { WorkspaceDialog } from '../workspace/WorkspaceControls';

export function AgreementTerms({
  school,
  terms,
  historical = false,
}: {
  school: { name: string; kind: string };
  terms?: string;
  historical?: boolean;
}) {
  const k12 = isK12School(school.kind);
  return (
    <WorkspaceDialog
      action="View"
      title={historical ? 'Agreement terms at upload' : 'Institution agreement terms'}
    >
      {() => (
        <>
          {terms?.trim() ? (
            <p className="workspace-detail-copy">{terms}</p>
          ) : (
            <>
              <p>
                <strong>Sample MOU</strong> · YERH and {school.name}
              </p>
              <dl className="workspace-profile">
                <div>
                  <dt>Programme</dt>
                  <dd>
                    {k12
                      ? 'Dedicated multi-tenant IOMAD school subdomain for digital holiday homework, online assignments, quizzes, and teacher marking.'
                      : 'Members undertake venture incubation at their own pace, with stage assessments and access to programme resources.'}
                  </dd>
                </div>
                <div>
                  <dt>Institution commitments</dt>
                  <dd>
                    {k12
                      ? 'Appoint a Principal/Headteacher portal manager, maintain accurate class/teacher/student rosters with parental consent, and oversee marking.'
                      : 'Appoint a programme lead, maintain the member register, and monitor participation and pathway progress.'}
                  </dd>
                </div>
                <div>
                  <dt>YERH commitments</dt>
                  <dd>
                    {k12
                      ? 'Provision and host the school’s isolated IOMAD subdomain, keep learner data segregated from other schools, and provide administrator onboarding support.'
                      : 'Provide the pathway materials, review programme assessment evidence, and issue certificates for eligible learners.'}
                  </dd>
                </div>
                <div>
                  <dt>Learner records &amp; child data protection</dt>
                  <dd>
                    {k12
                      ? 'Student admission numbers, parent phone credentials, and homework submissions remain strictly isolated inside the school’s IOMAD tenant in compliance with the Kenya Data Protection Act.'
                      : 'Use student information for programme delivery and reporting. Share public success stories only with the institution’s permission.'}
                  </dd>
                </div>
                <div>
                  <dt>Term &amp; renewal</dt>
                  <dd>
                    Both teams review portal usage and agreement terms annually or before each new
                    academic year.
                  </dd>
                </div>
              </dl>
            </>
          )}
        </>
      )}
    </WorkspaceDialog>
  );
}

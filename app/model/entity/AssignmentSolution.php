<?php

namespace App\Model\Entity;

use App\Helpers\Points;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use DateTime;

#[ORM\Entity]
class AssignmentSolution
{
    use FlagAccessor;

    public const JOB_TYPE = "student";

    /**
     * @var \Ramsey\Uuid\UuidInterface
     */
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: \Ramsey\Uuid\Doctrine\UuidGenerator::class)]
    protected $id;

    #[ORM\Column(type: 'string', length: 1024)]
    protected $note;

    /**
     * @var ?Assignment
     */
    #[ORM\ManyToOne(targetEntity: Assignment::class, inversedBy: 'assignmentSolutions')]
    protected $assignment;

    public function getAssignment(): ?Assignment
    {
        return $this->assignment->isDeleted() ? null : $this->assignment;
    }

    /**
     * Determine if submission was made after deadline (the last one).
     * @return bool
     */
    public function isAfterDeadline(): bool
    {
        return $this->assignment->isAfterDeadline($this->solution->getCreatedAt());
    }

    /**
     * Determine if the submission was made after the first deadline.
     */
    public function isAfterFirstDeadline(): bool
    {
        return $this->assignment->isAfterFirstDeadline($this->solution->getCreatedAt());
    }

    public function getMaxPoints()
    {
        return $this->assignment->getMaxPoints($this->solution->getCreatedAt());
    }

    /**
     * @var Solution
     */
    #[ORM\ManyToOne(targetEntity: Solution::class, cascade: ['persist', 'remove'], fetch: 'EAGER')]
    protected $solution;

    #[ORM\Column(type: 'boolean')]
    protected $accepted;

    /**
     * If true, the student is requesting a code review for this solution.
     * One solution of one solver at most may have this flag set (similarly to accepted flag).
     * The flag is automatically reset when review is saved.
     */
    #[ORM\Column(type: 'boolean')]
    protected $reviewRequest = false;

    /**
     * Time when a review was started.
     */
    #[ORM\Column(type: 'datetime', nullable: true)]
    protected $reviewStartedAt = null;

    /**
     * Time when a review was closed (and the students were duly notified the comments are complete).
     * Not null value also marks the solution as "reviewed" (replaces previous bool flag).
     */
    #[ORM\Column(type: 'datetime', nullable: true)]
    protected $reviewedAt = null;

    /**
     * Number of issues made in review comments. This is an aggregated cached value so it can be accessed faster.
     * The number of issues is computed when (and updated after) the review is closed.
     * When the review is open, the number of issues is kept 0, regardless of how many issue comments exist.
     */
    #[ORM\Column(type: 'integer')]
    protected $issues = 0;

    #[ORM\Column(type: 'decimal', precision: 9, scale: 3)]
    protected $bonusPoints;

    #[ORM\Column(type: 'decimal', precision: 9, scale: 3, nullable: true)]
    protected $overriddenPoints;

    /**
     * Get points acquired by evaluation. If evaluation is not present return null.
     */
    public function getPoints(): int|float|null
    {
        if ($this->overriddenPoints !== null) {
            return Points::normalize($this->overriddenPoints);
        }

        if ($this->lastSubmission === null) {
            return null;
        }

        $evaluation = $this->lastSubmission->getEvaluation();
        if ($evaluation === null) {
            return null;
        }

        return $evaluation->getPoints();
    }

    /**
     * Get total points which this solution got. Including bonus points and points
     * for evaluation.
     */
    public function getTotalPoints(): int|float
    {
        return Points::sum([$this->getPoints(), $this->getBonusPoints()]);
    }

    /**
     * Note that order by annotation has to be present!
     */
    #[ORM\OneToMany(
        targetEntity: AssignmentSolutionSubmission::class,
        mappedBy: 'assignmentSolution',
        cascade: ['remove']
    )]
    #[ORM\OrderBy(['submittedAt' => SortDirection::Descending])]
    protected $submissions;

    /**
     * This is a reference to the last (by submittedAt) submission attached to this solution.
     * The reference should speed up loading in many cases since the last submission is the only one that counts.
     * However, this behavior might be altered in the future, so we can actively select which submission is relevant.
     *
     * @var AssignmentSolutionSubmission|null
     */
    #[ORM\OneToOne(targetEntity: AssignmentSolutionSubmission::class, fetch: 'EAGER', cascade: ['persist'])]
    protected $lastSubmission = null;

    /**
     * @return string[]
     */
    public function getSubmissionsIds(): array
    {
        return $this->submissions->map(
            function (AssignmentSolutionSubmission $submission) {
                return $submission->getId();
            }
        )->getValues();
    }

    /**
     * Incremental counter marking submission attempts of one user solving one assignment (one-based).
     * Each solution gets an unique marker (per user x assignment) which is immutable,
     * so it will hold even when some solutions get deleted.
     */
    #[ORM\Column(type: 'integer')]
    protected $attemptIndex;

    #[ORM\OneToMany(targetEntity: ReviewComment::class, mappedBy: 'solution')]
    protected $reviewComments;

    /**
     * @var PlagiarismDetectionBatch|null
     * Refers to last plagiarism detection batch, in which similarities were detected for this solution.
     * If null, no similarities were detected (yet).
     */
    #[ORM\ManyToOne(targetEntity: PlagiarismDetectionBatch::class)]
    protected $plagiarismBatch = null;

    /**
     * AssignmentSolution constructor.
     */
    private function __construct()
    {
        $this->accepted = false;
        $this->reviewRequest = false;
        $this->bonusPoints = Points::toColumn(0);
        $this->submissions = new ArrayCollection();
        $this->overriddenPoints = null;
        $this->reviewComments = new ArrayCollection();
    }

    /**
     * The name of the user
     * @param string $note
     * @param Assignment $assignment
     * @param Solution $solution
     * @return AssignmentSolution
     */
    public static function createSolution(
        string $note,
        Assignment $assignment,
        Solution $solution,
        int $attemptIndex,
    ) {
        $entity = new AssignmentSolution();
        $entity->assignment = $assignment;
        $entity->note = $note;
        $entity->solution = $solution;
        $entity->attemptIndex = $attemptIndex;
        return $entity;
    }

    /*
     * Accessors
     */

    public function getId(): ?string
    {
        return $this->id === null ? null : (string)$this->id;
    }

    public function isAccepted(): bool
    {
        return $this->accepted;
    }

    public function setAccepted(bool $accepted): void
    {
        $this->accepted = $accepted;
    }

    public function isReviewRequested(): bool
    {
        return $this->reviewRequest;
    }

    public function setReviewRequest(bool $request = true): void
    {
        $this->reviewRequest = $request;
    }

    public function canSetReviewRequest(bool $request): bool
    {
        return !$request || !$this->isReviewed();
    }

    public function isReviewed(): bool
    {
        return $this->reviewedAt !== null;
    }

    public function getReviewedAt(): ?DateTime
    {
        return $this->reviewedAt;
    }

    public function setReviewedAt(?DateTime $reviewedAt): void
    {
        $this->reviewedAt = $reviewedAt;
        if ($reviewedAt) {
            $this->reviewRequest = false;
        }
    }

    public function getReviewStartedAt(): ?DateTime
    {
        return $this->reviewStartedAt;
    }

    public function setReviewStartedAt(?DateTime $reviewStartedAt): void
    {
        $this->reviewStartedAt = $reviewStartedAt;
    }

    public function getIssuesCount(): int
    {
        return $this->issues;
    }

    public function setIssuesCount(int $issues): void
    {
        $this->issues = $issues;
    }

    public function getReviewComments(): Collection
    {
        return $this->reviewComments;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    public function getSolution(): Solution
    {
        return $this->solution;
    }

    public function getBonusPoints(): int|float
    {
        return Points::normalize($this->bonusPoints);
    }

    public function setBonusPoints(int|float $bonusPoints): void
    {
        $this->bonusPoints = Points::toColumn($bonusPoints);
    }

    public function getOverriddenPoints(): int|float|null
    {
        return Points::normalize($this->overriddenPoints);
    }

    public function setOverriddenPoints(int|float|null $overriddenPoints): void
    {
        $this->overriddenPoints = Points::toColumn($overriddenPoints);
    }

    /**
     * @return Collection<AssignmentSolutionSubmission>
     */
    public function getSubmissions(): Collection
    {
        return $this->submissions;
    }

    public function getLastSubmission(): ?AssignmentSolutionSubmission
    {
        return $this->lastSubmission;
    }

    public function setLastSubmission(?AssignmentSolutionSubmission $lastSubmission): void
    {
        $this->lastSubmission = $lastSubmission;
    }

    public function getAttemptIndex(): int
    {
        return $this->attemptIndex;
    }

    public function getPlagiarismBatch(): ?PlagiarismDetectionBatch
    {
        return $this->plagiarismBatch;
    }

    public function setPlagiarismBatch(?PlagiarismDetectionBatch $batch = null)
    {
        $this->plagiarismBatch = $batch;
    }
}

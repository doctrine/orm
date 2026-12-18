<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Tests\OrmFunctionalTestCase;

class ExtraLazyCompositeIdentifierContainsKeyTest extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchemaForModels(
            ContainsKeyPost::class,
            ContainsKeyTag::class,
            ContainsKeyPage::class,
            ContainsKeyLabel::class,
        );
    }

    public function testContainsKeyOnOwningSideIndexedByPartOfACompositeIdentifier(): void
    {
        $post = new ContainsKeyPost();
        $post->tags->set(1, new ContainsKeyTag(1, 5));
        $post->tags->set(2, new ContainsKeyTag(2, 6));

        $other = new ContainsKeyTag(3, 5);

        $this->_em->persist($post);
        $this->_em->persist($other);
        $this->_em->flush();
        $this->_em->clear();

        $post = $this->_em->find(ContainsKeyPost::class, $post->id);

        self::assertTrue($post->tags->containsKey(1));
        self::assertTrue($post->tags->containsKey(2));
        self::assertFalse($post->tags->containsKey(3));
        self::assertFalse($post->tags->containsKey(5));
        self::assertFalse($post->tags->isInitialized());
    }

    public function testContainsKeyOnInverseSideIndexedByPartOfACompositeIdentifier(): void
    {
        $label = new ContainsKeyLabel(1, 5);
        $page  = new ContainsKeyPage();
        $label->pages->add($page);
        $page->labels->set(1, $label);

        $other = new ContainsKeyLabel(3, 5);

        $this->_em->persist($page);
        $this->_em->persist($label);
        $this->_em->persist($other);
        $this->_em->flush();
        $this->_em->clear();

        $page = $this->_em->find(ContainsKeyPage::class, $page->id);

        self::assertTrue($page->labels->containsKey(1));
        self::assertFalse($page->labels->containsKey(3));
        self::assertFalse($page->labels->containsKey(5));
        self::assertFalse($page->labels->isInitialized());
    }
}

#[ORM\Entity]
class ContainsKeyPost
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    /** @var Collection<int, ContainsKeyTag> */
    #[ORM\ManyToMany(targetEntity: ContainsKeyTag::class, fetch: 'EXTRA_LAZY', indexBy: 'a', cascade: ['persist'])]
    #[ORM\JoinTable(name: 'contains_key_post_tag')]
    #[ORM\JoinColumn(name: 'post_id', referencedColumnName: 'id')]
    #[ORM\InverseJoinColumn(name: 'tag_a', referencedColumnName: '`group`')]
    #[ORM\InverseJoinColumn(name: 'tag_b', referencedColumnName: '`order`')]
    public Collection $tags;

    public function __construct()
    {
        $this->tags = new ArrayCollection();
    }
}

#[ORM\Entity]
class ContainsKeyTag
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: '`group`')]
        public int $a,
        #[ORM\Id]
        #[ORM\Column(name: '`order`')]
        public int $b,
    ) {
    }
}

#[ORM\Entity]
class ContainsKeyPage
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public int|null $id = null;

    /** @var Collection<int, ContainsKeyLabel> */
    #[ORM\ManyToMany(targetEntity: ContainsKeyLabel::class, mappedBy: 'pages', fetch: 'EXTRA_LAZY', indexBy: 'a')]
    public Collection $labels;

    public function __construct()
    {
        $this->labels = new ArrayCollection();
    }
}

#[ORM\Entity]
class ContainsKeyLabel
{
    /** @var Collection<int, ContainsKeyPage> */
    #[ORM\ManyToMany(targetEntity: ContainsKeyPage::class, inversedBy: 'labels')]
    #[ORM\JoinTable(name: 'contains_key_label_page')]
    #[ORM\JoinColumn(name: 'label_a', referencedColumnName: 'a')]
    #[ORM\JoinColumn(name: 'label_b', referencedColumnName: 'b')]
    #[ORM\InverseJoinColumn(name: 'page_id', referencedColumnName: 'id')]
    public Collection $pages;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public int $a,
        #[ORM\Id]
        #[ORM\Column]
        public int $b,
    ) {
        $this->pages = new ArrayCollection();
    }
}
